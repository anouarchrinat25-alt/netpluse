<?php
namespace Tests\Feature;

use App\Jobs\PollDevice;
use App\Jobs\SendAlertNotification;
use App\Models\Device;
use App\Models\TopologyLink;
use App\Models\User;
use App\Services\AlertService;
use App\Services\NetworkMonitorService;
use App\Services\PingProbe;
use App\Services\SnmpReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SimulationTest extends TestCase {
    use RefreshDatabase;

    protected function setUp(): void {
        parent::setUp();
        Queue::fake();
        config(['netpulse.allowed_cidrs'=>['127.0.0.0/8']]);
        $this->actingAs(User::factory()->create(['role'=>'admin']));
    }
    private function real(): Device {
        return Device::create(['name'=>'Real PC','type'=>'pc','ip_address'=>'127.0.0.1','snmp_enabled'=>false]);
    }
    private function virtual(): Device {
        $this->post(route('simulation.store'),[
            'name'=>'Virtual PC','type'=>'pc','simulation_scenario'=>'normal','poll_interval'=>2,
        ])->assertSessionHasNoErrors()->assertRedirect();
        return Device::where('is_virtual',true)->firstOrFail();
    }
    public function test_virtual_equipment_evolves_without_any_network_probe_or_notification(): void {
        $device=$this->virtual();
        $this->assertStringStartsWith('192.0.2.',$device->ip_address);
        $this->assertFalse($device->snmp_enabled);
        $ping=$this->mock(PingProbe::class);$ping->shouldNotReceive('probe');
        $snmp=$this->mock(SnmpReader::class);$snmp->shouldNotReceive('collect');
        $monitor=new NetworkMonitorService($ping,$snmp,new AlertService());
        $monitor->pollDevice($device);
        $first=$device->fresh()->cpu_usage;
        $this->travel(2)->seconds();
        $monitor->pollDevice($device);
        $this->assertNotSame($first,$device->fresh()->cpu_usage);
        $this->assertSame(2,$device->measurements()->count());
        $this->assertSame(2,$device->interfaces()->firstOrFail()->samples()->count());
        $this->post(route('simulation.scenario',$device),['simulation_scenario'=>'offline'])->assertRedirect();
        $monitor->pollDevice($device);
        $this->assertSame('down',$device->fresh()->status);
        $this->assertNull($device->fresh()->cpu_usage);
        $this->assertStringStartsWith('[SIMULATION]', $device->alerts()->where('event_key','availability')->firstOrFail()->message);
        Queue::assertPushed(PollDevice::class);
        Queue::assertNotPushed(SendAlertNotification::class);
        $this->post(route('simulation.scenario',$device),['simulation_scenario'=>'normal'])->assertRedirect();
        $monitor->pollDevice($device);
        $this->assertSame('up',$device->fresh()->status);
        $this->assertSame(0,$device->alerts()->where('event_key','availability')->whereNull('resolved_at')->count());
    }

    public function test_demo_is_idempotent_source_is_visible_and_cleanup_preserves_real_devices(): void {
        $real=$this->real();
        $this->post(route('simulation.demo'))->assertRedirect();
        $this->post(route('simulation.demo'))->assertRedirect();
        $this->assertSame(4,Device::source('virtual')->count());
        $this->assertSame(3,TopologyLink::count());
        $this->get('/simulation')->assertOk()->assertSee('Générer le réseau démo');
        foreach(['/','/devices','/topology','/reports','/alerts'] as $url) $this->get($url.'?source=virtual')->assertOk();
        $virtual=Device::source('virtual')->firstOrFail();
        $this->get(route('devices.show',$virtual))->assertOk()->assertSee('Données simulées');
        $this->getJson('/api/status?source=virtual')->assertOk()->assertJsonPath('stats.total',4)->assertJsonPath('devices.0.is_virtual',true);
        $this->getJson('/api/status?source=real')->assertOk()->assertJsonPath('stats.total',1)->assertJsonPath('devices.0.id',$real->id);
        $this->put(route('devices.update',$virtual),[])->assertForbidden();
        $this->delete(route('simulation.clear'))->assertRedirect();
        $this->assertSame(0,Device::source('virtual')->count());
        $this->assertDatabaseHas('devices',['id'=>$real->id,'is_virtual'=>false]);
        $this->assertSame(0,TopologyLink::count());
    }
    public function test_viewer_cannot_create_or_clear_and_real_device_cannot_be_simulated(): void {
        $real=$this->real();
        $this->post(route('simulation.scenario',$real),['simulation_scenario'=>'offline'])->assertNotFound();
        $this->actingAs(User::factory()->create(['role'=>'viewer']));
        $this->get(route('simulation.index'))->assertForbidden();
        $this->post(route('simulation.demo'))->assertForbidden();
        $this->delete(route('simulation.clear'))->assertForbidden();
    }
}
