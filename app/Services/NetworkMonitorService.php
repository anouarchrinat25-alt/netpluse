<?php

namespace App\Services;

use App\Models\Device;

class NetworkMonitorService
{
    public function pollDevice(Device $device): Device
    {
        $pingResult = $this->ping($device->ip_address);

        if (!$pingResult['reachable']) {
            $device->update([
                'status' => 'down',
                'latency_ms' => null,
                'cpu_usage' => null,
                'ram_usage' => null,
                'last_checked_at' => now(),
            ]);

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

        // Compatible Ubuntu ("time=12.4 ms") et Windows FR/EN ("temps=12ms", "time<1ms")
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

        $timeout = 1000000; // 1 seconde
        $retries = 1;

        // 1. Uptime (sysUpTime.0)
        $rawUptime = @snmp2_get($ip, $community, '1.3.6.1.2.1.1.3.0', $timeout, $retries);
        if ($rawUptime === false) {
            return $result;
        }

        if (preg_match('/\)\s*(.+)$/', $rawUptime, $m)) {
            $result['uptime'] = trim($m[1]);
        } else {
            $result['uptime'] = $this->cleanSnmpValue($rawUptime);
        }

        // 2. CPU Usage (hrProcessorLoad puis fallback UCD-SNMP ssCpuIdle)
        $cpuWalk = @snmp2_walk($ip, $community, '1.3.6.1.2.1.25.3.3.1.2', $timeout, $retries);
        if (is_array($cpuWalk) && count($cpuWalk) > 0) {
            $loads = array_map(fn($v) => (int) $this->cleanSnmpValue($v), $cpuWalk);
            $result['cpu_usage'] = (int) round(array_sum($loads) / count($loads));
        } else {
            $cpuIdle = @snmp2_get($ip, $community, '1.3.6.1.4.1.2021.11.11.0', $timeout, $retries);
            if ($cpuIdle !== false) {
                $idle = (int) $this->cleanSnmpValue($cpuIdle);
                $result['cpu_usage'] = max(0, min(100, 100 - $idle));
            }
        }

        // 3. RAM Usage (hrStorageTable -> hrStorageRam)
        $storageTypes = @snmp2_real_walk($ip, $community, '1.3.6.1.2.1.25.2.3.1.2', $timeout, $retries);
        if (is_array($storageTypes)) {
            foreach ($storageTypes as $oid => $typeVal) {
                if (str_contains($typeVal, '25.2.1.2') || str_contains($typeVal, 'hrStorageRam')) {
                    if (preg_match('/\.(\d+)$/', $oid, $idxMatch)) {
                        $idx = $idxMatch[1];
                        $rawSize = @snmp2_get($ip, $community, "1.3.6.1.2.1.25.2.3.1.5.{$idx}", $timeout, $retries);
                        $rawUsed = @snmp2_get($ip, $community, "1.3.6.1.2.1.25.2.3.1.6.{$idx}", $timeout, $retries);

                        $size = (float) $this->cleanSnmpValue((string) $rawSize);
                        $used = (float) $this->cleanSnmpValue((string) $rawUsed);

                        if ($size > 0) {
                            $result['ram_usage'] = (int) round(($used / $size) * 100);
                        }
                        break;
                    }
                }
            }
        }

        return $result;
    }

    private function cleanSnmpValue(string $value): string
    {
        return trim(preg_replace('/^[A-Za-z0-9\-]+:\s*/', '', $value), " \t\n\r\0\x0B\"");
    }
}
