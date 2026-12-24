<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\Device;

class NetworkMonitorService
{
    public function pollDevice(Device $device): Device
    {
        $previousStatus = $device->status;
        $pingResult = $this->ping($device->ip_address);

        if (!$pingResult['reachable']) {
            $device->update([
                'status' => 'down',
                'latency_ms' => null,
                'cpu_usage' => null,
                'ram_usage' => null,
                'last_checked_at' => now(),
            ]);

            if ($previousStatus !== 'down') {
                Alert::create([
                    'device_id' => $device->id,
                    'severity' => 'critical',
                    'message' => "Panne détectée : {$device->name} ({$device->ip_address}) est hors ligne (DOWN).",
                ]);
            }

            return $device;
        }

        $snmpData = $this->pollSnmp($device->ip_address, $device->snmp_community);

        $device->update([
            'status' => 'up',
            'latency_ms' => $pingResult['latency_ms'],
            'cpu_usage' => $snmpData['cpu_usage'],
            'ram_usage' => $snmpData['ram_usage'],
            'uptime' => $snmpData['uptime'],
            'last_checked_at' => now(),
        ]);

        if ($previousStatus === 'down') {
            Alert::create([
                'device_id' => $device->id,
                'severity' => 'info',
                'message' => "Rétablissement : {$device->name} ({$device->ip_address}) est de nouveau en ligne ({$pingResult['latency_ms']} ms).",
            ]);
        }

        $this->checkResourceThresholds($device, $snmpData['cpu_usage'], $snmpData['ram_usage']);

        return $device;
    }

    public function pollAll(): int
    {
        $devices = Device::all();
        foreach ($devices as $device) {
            $this->pollDevice($device);
        }

        return $devices->count();
    }

    private function checkResourceThresholds(Device $device, ?int $cpu, ?int $ram): void
    {
        if ($cpu !== null && $cpu >= 85) {
            $recent = Alert::where('device_id', $device->id)
                ->where('severity', 'warning')
                ->where('message', 'like', '%CPU%')
                ->where('created_at', '>=', now()->subMinutes(10))
                ->exists();

            if (!$recent) {
                Alert::create([
                    'device_id' => $device->id,
                    'severity' => 'warning',
                    'message' => "Surcharge CPU ({$cpu}%) sur {$device->name} ({$device->ip_address}).",
                ]);
            }
        }

        if ($ram !== null && $ram >= 85) {
            $recent = Alert::where('device_id', $device->id)
                ->where('severity', 'warning')
                ->where('message', 'like', '%RAM%')
                ->where('created_at', '>=', now()->subMinutes(10))
                ->exists();

            if (!$recent) {
                Alert::create([
                    'device_id' => $device->id,
                    'severity' => 'warning',
                    'message' => "Saturation RAM ({$ram}%) sur {$device->name} ({$device->ip_address}).",
                ]);
            }
        }
    }

    private function ping(string $ip): array
    {
        $escapedIp = escapeshellarg($ip);
        $isWindows = PHP_OS_FAMILY === 'Windows';

        $command = $isWindows
            ? "ping -n 1 -w 1000 {$escapedIp}"
            : "ping -c 1 -W 1 {$escapedIp}";

        $output = [];
        $exitCode = 1;
        exec($command, $output, $exitCode);

        if ($exitCode !== 0) {
            return ['reachable' => false, 'latency_ms' => null];
        }

        $text = implode("\n", $output);

        if (preg_match('/(?:time|temps)\s*([=<])\s*([0-9.]+)\s*ms/i', $text, $matches)) {
            $latency = $matches[1] === '<' ? 0.5 : round((float) $matches[2], 2);
            return ['reachable' => true, 'latency_ms' => $latency];
        }

        return ['reachable' => false, 'latency_ms' => null];
    }

    private function pollSnmp(string $ip, string $community): array
    {
        $result = [
            'cpu_usage' => null,
            'ram_usage' => null,
            'uptime' => null,
        ];

        if (!function_exists('snmp2_get') || !function_exists('snmp2_walk')) {
            return $result;
        }

        $timeout = 1500000;
        $retries = 1;

        // 1. Uptime (MIB-II standard)
        $rawUptime = @snmp2_get($ip, $community, '1.3.6.1.2.1.1.3.0', $timeout, $retries);
        if ($rawUptime === false || stripos($rawUptime, 'No Such') !== false) {
            return $result;
        }

        if (preg_match('/\)\s*(.+)$/', $rawUptime, $m)) {
            $result['uptime'] = trim($m[1]);
        } else {
            $result['uptime'] = trim(preg_replace('/^[A-Za-z0-9\-]+:\s*/', '', $rawUptime));
        }

        // 2. CPU : Linux/Windows (HOST-RESOURCES / UCD) puis Cisco (CISCO-PROCESS-MIB)
        $cpuOids = [
            '1.3.6.1.2.1.25.3.3.1.2',       // hrProcessorLoad
            '1.3.6.1.4.1.9.9.109.1.1.1.1.7', // Cisco cpmCPUTotal1minRev
            '1.3.6.1.4.1.9.9.109.1.1.1.1.6', // Cisco cpmCPUTotal5secRev
            '1.3.6.1.4.1.9.9.109.1.1.1.1.4', // Cisco cpmCPUTotal1min
        ];

        foreach ($cpuOids as $oid) {
            $loads = $this->extractNumbers(@snmp2_walk($ip, $community, $oid, $timeout, $retries));
            if (count($loads) > 0) {
                $result['cpu_usage'] = (int) round(array_sum($loads) / count($loads));
                break;
            }
        }

        if ($result['cpu_usage'] === null) {
            $idleVals = $this->extractNumbers(@snmp2_get($ip, $community, '1.3.6.1.4.1.2021.11.11.0', $timeout, $retries));
            if (count($idleVals) > 0) {
                $result['cpu_usage'] = max(0, min(100, (int) round(100 - $idleVals[0])));
            }
        }

        // 3. RAM : Linux/Windows (HOST-RESOURCES-MIB)
        $storageTypes = @snmp2_real_walk($ip, $community, '1.3.6.1.2.1.25.2.3.1.2', $timeout, $retries);
        if (is_array($storageTypes)) {
            foreach ($storageTypes as $oid => $typeVal) {
                if (str_contains($typeVal, '25.2.1.2') || str_contains($typeVal, 'hrStorageRam')) {
                    if (preg_match('/\.(\d+)$/', $oid, $idxMatch)) {
                        $idx = $idxMatch[1];
                        $sizeVals = $this->extractNumbers(@snmp2_get($ip, $community, "1.3.6.1.2.1.25.2.3.1.5.{$idx}", $timeout, $retries));
                        $usedVals = $this->extractNumbers(@snmp2_get($ip, $community, "1.3.6.1.2.1.25.2.3.1.6.{$idx}", $timeout, $retries));

                        if (count($sizeVals) > 0 && count($usedVals) > 0 && $sizeVals[0] > 0) {
                            $result['ram_usage'] = (int) round(($usedVals[0] / $sizeVals[0]) * 100);
                        }
                        break;
                    }
                }
            }
        }

        // 4. RAM Cisco IOS-XE / IOS (CISCO-ENHANCED-MEMPOOL-MIB puis CISCO-MEMORY-POOL-MIB)
        if ($result['ram_usage'] === null) {
            $ciscoMemPairs = [
                ['1.3.6.1.4.1.9.9.221.1.1.1.1.7',  '1.3.6.1.4.1.9.9.221.1.1.1.1.8'],  // IOS-XE 32-bit
                ['1.3.6.1.4.1.9.9.221.1.1.1.1.18', '1.3.6.1.4.1.9.9.221.1.1.1.1.20'], // IOS-XE 64-bit
                ['1.3.6.1.4.1.9.9.48.1.1.1.5',     '1.3.6.1.4.1.9.9.48.1.1.1.6'],     // IOS classique
            ];

            foreach ($ciscoMemPairs as [$usedOid, $freeOid]) {
                $usedList = $this->extractNumbers(@snmp2_walk($ip, $community, $usedOid, $timeout, $retries));
                $freeList = $this->extractNumbers(@snmp2_walk($ip, $community, $freeOid, $timeout, $retries));

                if (count($usedList) > 0 && count($freeList) > 0) {
                    $totalUsed = array_sum($usedList);
                    $totalFree = array_sum($freeList);
                    if (($totalUsed + $totalFree) > 0) {
                        $result['ram_usage'] = (int) round(($totalUsed / ($totalUsed + $totalFree)) * 100);
                        break;
                    }
                }
            }
        }

        return $result;
    }

    private function extractNumbers(array|string|false $raw): array
    {
        if ($raw === false) {
            return [];
        }

        $items = is_array($raw) ? $raw : [$raw];
        $numbers = [];

        foreach ($items as $val) {
            if (!is_string($val) || stripos($val, 'No Such') !== false) {
                continue;
            }
            if (preg_match('/(-?\d+(?:\.\d+)?)\s*$/', trim($val), $matches)) {
                $numbers[] = (float) $matches[1];
            }
        }

        return $numbers;
    }
}
