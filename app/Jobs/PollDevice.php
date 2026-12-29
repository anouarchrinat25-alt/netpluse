<?php
namespace App\Jobs;
use App\Models\Device;
use App\Services\NetworkMonitorService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Queue\Queueable;
class PollDevice implements ShouldQueue, ShouldBeUnique {
    use Queueable;
    public int $timeout=120;
    public int $tries=1;
    public int $uniqueFor=300;
    public function __construct(public int $deviceId) {}
    public function uniqueId(): string { return (string)$this->deviceId; }
    public function handle(NetworkMonitorService $service): void {
        \Illuminate\Support\Facades\Cache::put('netpulse.worker_at',now()->toIso8601String(),now()->addDays(2));
        if ($device=Device::find($this->deviceId)) $service->pollDevice($device);
    }
}
