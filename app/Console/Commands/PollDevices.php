<?php
namespace App\Console\Commands;
use App\Jobs\PollDevice;
use App\Models\Device;
use App\Models\MonitorSetting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
class PollDevices extends Command {
    protected $signature='netpulse:poll {--force : Planifier tous les équipements}';
    protected $description='Planifie la supervision ICMP et SNMP des équipements arrivés à échéance';
    public function handle(): int {
        Cache::put('netpulse.scheduler_at',now()->toIso8601String(),now()->addDays(2));
        $count=0;$default=MonitorSetting::preferences()['poll_interval'];
        Device::chunkById(100,function($devices) use ($default,&$count) {
            foreach ($devices as $d) {
                if (!$d->is_virtual && !\App\Support\NetworkScope::allows($d->ip_address)) continue;
                $interval=(int)($d->poll_interval??$default);
                // For fast intervals, schedule attempts by cadence, not time
                // after probe completion. Unique jobs prevent duplicate queued
                // or in-progress probes. For slower intervals keep the existing
                // last-measurement rule.
                $due=$this->option('force') || $interval===2;
                if (!$due && $interval<=15 && $interval>=5) {
                    $due=Cache::add('netpulse:cadence:'.$d->id.':'.$interval,true,$interval);
                } elseif (!$due) {
                    $due=!$d->last_checked_at || $d->last_checked_at->lte(now()->subSeconds($interval));
                }
                if ($due) {
                    PollDevice::dispatch($d->id);$count++;
                }
            }
        });
        $this->info("$count tentative(s) de planification (les doublons sont ignorés).");return self::SUCCESS;
    }
}
