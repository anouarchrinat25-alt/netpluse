<?php

namespace App\Console\Commands;

use App\Services\NetworkMonitorService;
use Illuminate\Console\Command;

class PollDevices extends Command
{
    protected $signature = 'netpulse:poll';
    protected $description = 'Supervise tous les équipements réseau via Ping ICMP et SNMP';

    public function handle(NetworkMonitorService $monitor): int
    {
        $count = $monitor->pollAll();
        $this->info("Supervision terminée : {$count} équipement(s) vérifié(s).");

        return self::SUCCESS;
    }
}
