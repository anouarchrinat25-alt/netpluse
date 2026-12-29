<?php

namespace Tests\Feature;

use App\Jobs\SendAlertNotification;
use App\Models\Device;
use App\Models\MonitorSetting;
use App\Models\User;
use App\Services\AlertService;
use App\Services\NetworkMonitorService;
use App\Services\PingProbe;
use App\Services\SnmpReader;
use App\Support\NetworkScope;
use App\Support\Series;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MonitoringIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['netpulse.allowed_cidrs' => ['127.0.0.0/8']]);
        Queue::fake();
        $this->freezeTime();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    private function device(array $values = []): Device
    {
        return Device::create($values + [
            'name' => 'Hôte', 'ip_address' => '127.0.0.1',
            'type' => 'pc', 'snmp_enabled' => false,
        ])->refresh();
    }

    public function test_default_source_is_real_and_stale_metrics_are_not_current(): void
    {
        $real = $this->device([
            'status' => 'up', 'cpu_usage' => 82, 'latency_ms' => 4.5,
            'poll_interval' => 2, 'last_checked_at' => now()->subSeconds(20),
        ]);
        $this->device(['ip_address' => '192.0.2.1', 'is_virtual' => true]);
        $this->getJson('/api/status')->assertOk()
            ->assertJsonPath('stats.total', 1)
            ->assertJsonPath('stats.stale', 1)
            ->assertJsonPath('stats.health', null)
            ->assertJsonPath('devices.0.status', 'stale')
            ->assertJsonPath('devices.0.cpu_usage', null)
            ->assertJsonPath('devices.0.latency_ms', null);
        $this->assertSame(82, $real->fresh()->cpu_usage);
        $this->getJson('/api/status?source=all')->assertJsonPath('stats.total', 2);
        $this->get(route('devices.show', $real))->assertOk()->assertSee('Mesure périmée');
    }

    public function test_ip_change_preserves_but_excludes_old_measurements_and_alerts(): void
    {
        $device = $this->device();
        $device->measurements()->create(['status' => 'up', 'latency_ms' => 123, 'measured_at' => now(), 'generation' => 1]);
        $interface=$device->interfaces()->create(['if_index'=>1,'name'=>'eth0','generation'=>1]);
        $interface->samples()->create(['status'=>'up','in_bps'=>9000,'measured_at'=>now(),'generation'=>1]);
        $device->alerts()->create(['event_key'=>'cpu','severity'=>'warning','message'=>'Avant changement','generation'=>1]);
        $this->put(route('devices.update', $device), [
            'name' => 'Hôte', 'ip_address' => '127.0.0.2', 'type' => 'pc', 'snmp_enabled' => 0,
        ])->assertSessionHasNoErrors()->assertRedirect();
        $device->refresh();
        $this->assertSame(2, $device->monitor_generation);
        $this->assertSame(1, $device->measurements()->count());
        $this->assertSame(0, $device->currentMeasurements()->count());
        $this->assertSame(0, $device->currentInterfaces()->count());
        $this->assertSame(1, $interface->samples()->count());
        $this->assertNotNull($device->alerts()->first()->resolved_at);
        $this->assertDatabaseHas('device_identity_history', ['device_id'=>$device->id,'ip_address'=>'127.0.0.1','generation'=>1]);
        $this->get(route('devices.show', $device))->assertOk()->assertSee('Anciennes identités IP');
        $this->get(route('reports.index'))->assertOk()->assertDontSee('Avant changement');
    }

    public function test_threshold_changes_cannot_invalidate_device_override(): void
    {
        $this->device(['thresholds' => ['cpu_warning' => 90]]);
        $prefs = MonitorSetting::preferences();
        $prefs['cpu_warning'] = 70;
        $prefs['cpu_critical'] = 85;
        $this->put(route('settings.update'), $prefs)->assertSessionHasErrors('thresholds');
        $this->assertSame(95, MonitorSetting::preferences()['cpu_critical']);
    }

    public function test_alert_confirmation_severity_ack_recovery_and_maintenance(): void
    {
        $device = $this->device();
        $service = new AlertService();
        $service->update($device, 'cpu', 'warning', 'CPU élevé');
        $this->assertSame(0, $device->alerts()->count());
        $service->update($device, 'cpu', 'warning', 'CPU élevé');
        $alert = $device->alerts()->firstOrFail();
        $this->post(route('alerts.ack', $alert))->assertRedirect();
        $this->assertNotNull($alert->fresh()->acknowledged_at);
        $service->update($device, 'cpu', 'warning', 'CPU élevé');
        $this->assertSame(1, $device->alerts()->count());
        $service->update($device, 'cpu', 'critical', 'CPU critique');
        $service->update($device, 'cpu', 'critical', 'CPU critique');
        $this->assertEquals('critical', $device->alerts()->whereNull('resolved_at')->firstOrFail()->severity);
        $this->assertNotNull($alert->fresh()->resolved_at);
        $device->update(['maintenance_until' => now()->addMinute()]);
        $service->update($device, 'cpu', null, 'CPU normal');
        $service->update($device, 'cpu', null, 'CPU normal');
        $this->assertSame(1, $device->alerts()->whereNull('resolved_at')->count());
        $device->update(['maintenance_until' => null]);
        $service->update($device, 'cpu', null, 'CPU normal');
        $service->missing($device, 'cpu'); // missing reading must break the streak
        $service->update($device, 'cpu', null, 'CPU normal');
        $this->assertSame(1, $device->alerts()->whereNull('resolved_at')->count());
        $service->update($device, 'cpu', null, 'CPU normal');
        $this->assertSame(0, $device->alerts()->whereNull('resolved_at')->count());
        $this->assertSame(1, $device->alerts()->where('severity', 'info')->count());
    }

    public function test_missing_probe_and_failed_snmp_do_not_invent_current_values(): void
    {
        $device = $this->device(['status'=>'up','latency_ms'=>22,'cpu_usage'=>90,'last_checked_at'=>now()->subSeconds(30)]);
        $device->interfaces()->create(['if_index'=>2,'name'=>'eth1','generation'=>1,'status'=>'up','in_bps'=>9000,'sampled_at'=>now()->subSeconds(30)]);
        $ping=$this->mock(PingProbe::class);
        $ping->shouldReceive('probe')->once()->andReturn(['known'=>false,'reachable'=>false,'latency_ms'=>null,'packet_loss'=>null,'jitter_ms'=>null]);
        $snmp=$this->mock(SnmpReader::class);
        $snmp->shouldReceive('collect')->once()->andThrow(new \RuntimeException('secret'));
        (new NetworkMonitorService($ping,$snmp,new AlertService()))->pollDevice($device);
        $device->refresh();
        $this->assertSame('unknown',$device->status);
        $this->assertNull($device->cpu_usage);
        $this->assertNull($device->latency_ms);
        $this->assertNull($device->interfaces()->firstOrFail()->in_bps);
        $this->assertSame(30,$device->observed_interval_seconds);
        Queue::assertNotPushed(SendAlertNotification::class);
    }

    public function test_sql_series_aggregates_values_and_preserves_missing_bins(): void
    {
        $device = $this->device();
        $start = now()->subMinute();
        foreach ([10,30,null] as $value) {
            $device->measurements()->create(['generation'=>1,'status'=>'up','cpu_usage'=>$value,'measured_at'=>$start]);
        }
        $data=Series::chart($device->currentMeasurements(),['cpu_usage'],$start,now());
        $this->assertEquals(20,$data[0]['cpu_usage']);
        $this->assertTrue($data[0]['sampled']);
        $this->assertNull($data[1]['cpu_usage']);
        $this->assertFalse($data[1]['sampled']);
    }

    public function test_simulation_addresses_are_never_in_real_scope(): void
    {
        config(['netpulse.allowed_cidrs'=>['0.0.0.0/0','::/0']]);
        $this->assertFalse(NetworkScope::allows('192.0.2.1'));
        $this->assertFalse(NetworkScope::allows('::ffff:192.0.2.1'));
        $this->actingAs(User::factory()->create(['role'=>'viewer']));
        $this->post('/devices/poll')->assertForbidden();
        $this->post('/discovery',['cidr'=>'127.0.0.1/32','authorized'=>1])->assertForbidden();
        $this->put('/settings',[])->assertForbidden();
    }
}
