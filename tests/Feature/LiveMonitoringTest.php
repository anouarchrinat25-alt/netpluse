<?php

namespace Tests\Feature;

use App\Jobs\PollDevice;
use App\Models\Device;
use App\Models\MonitorSetting;
use App\Models\User;
use App\Support\Series;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class LiveMonitoringTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['netpulse.allowed_cidrs' => ['127.0.0.0/8']]);
        Queue::fake();
        $this->freezeTime();
    }

    private function device(string $ip, ?int $interval, int $secondsAgo): Device
    {
        return Device::create([
            'name' => $ip, 'ip_address' => $ip, 'type' => 'pc',
            'snmp_enabled' => false, 'poll_interval' => $interval,
            'last_checked_at' => now()->subSeconds($secondsAgo),
        ]);
    }

    public function test_two_second_tick_schedules_live_and_only_due_slower_devices(): void
    {
        $live = $this->device('127.0.0.1', 2, 1);
        $notDue = $this->device('127.0.0.2', 30, 10);
        $due = $this->device('127.0.0.3', 30, 30);
        $this->artisan('netpulse:poll')->assertSuccessful();

        Queue::assertPushed(PollDevice::class, fn ($job) => $job->deviceId === $live->id);
        Queue::assertPushed(PollDevice::class, fn ($job) => $job->deviceId === $due->id);
        Queue::assertNotPushed(PollDevice::class, fn ($job) => $job->deviceId === $notDue->id);
    }

    public function test_global_live_interval_applies_to_devices_without_override(): void
    {
        $this->assertSame(30, (int) MonitorSetting::preferences()['poll_interval']);
        MonitorSetting::create(['id' => 1, 'values' => ['poll_interval' => 2]]);
        $live = $this->device('127.0.0.4', null, 1);
        $slower = $this->device('127.0.0.5', 60, 10);
        $this->artisan('netpulse:poll')->assertSuccessful();

        Queue::assertPushed(PollDevice::class, fn ($job) => $job->deviceId === $live->id);
        Queue::assertNotPushed(PollDevice::class, fn ($job) => $job->deviceId === $slower->id);
    }

    public function test_admin_can_select_two_seconds_and_view_live_history(): void
    {
        $device = $this->device('127.0.0.1', 30, 1);
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->get(route('devices.edit', $device))->assertOk()->assertSee('2 s — Live');
        $this->put(route('devices.update', $device), [
            'name' => 'PC-Admin', 'ip_address' => $device->ip_address,
            'type' => 'pc', 'snmp_enabled' => 0, 'poll_interval' => 2,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('devices', ['id' => $device->id, 'poll_interval' => 2]);
        $this->get(route('devices.show', [$device, 'period' => '5m']))
            ->assertOk()->assertSee('5 min')->assertSee('Collecte cible : 2 s');
        [$period, $start, $end] = Series::range(null);
        $this->assertSame('5m', $period);
        $this->assertSame(300, $end->getTimestamp() - $start->getTimestamp());
        $this->assertCount(151, Series::chart($device->measurements(), ['cpu_usage'], $start, $end));
    }
}
