<?php

namespace App\Services;

use App\Jobs\SendAlertNotification;
use App\Models\Alert;
use App\Models\Device;
use Illuminate\Support\Facades\DB;

class AlertService
{
    private function candidates(Device $device, string $key)
    {
        return DB::table('alert_candidates')->where('device_id', $device->id)->where('event_key', $key);
    }

    public function missing(Device $device, string $key): void
    {
        $this->candidates($device, $key)->delete();
    }

    // Called under the per-device poll lock and DB transaction. Real changes
    // require two consecutive matching observations; simulation stays immediate.
    public function update(Device $device, string $key, ?string $severity, string $message): void
    {
        $pending = $this->candidates($device, $key);
        if ($device->inMaintenance()) {
            $pending->delete();
            return;
        }
        $active = $device->currentAlerts()->where('event_key', $key)
            ->whereNull('resolved_at')->whereIn('severity', ['warning', 'critical'])->latest()->first();
        if ($active?->severity === $severity) {
            $pending->delete();
            return;
        }
        if (!$device->is_virtual) {
            $candidate = $severity ?? 'recovery';
            $previous = $pending->first();
            $maxGap = max(30, 3 * (int) ($device->poll_interval ?? \App\Models\MonitorSetting::preferences()['poll_interval']));
            if (!$previous || $previous->candidate !== $candidate || now()->diffInSeconds(\Illuminate\Support\Carbon::parse($previous->observed_at), true) > $maxGap) {
                DB::table('alert_candidates')->updateOrInsert(
                    ['device_id' => $device->id, 'event_key' => $key],
                    ['candidate' => $candidate, 'observations' => 1, 'observed_at' => now()]
                );
                return;
            }
        }
        $pending->delete();

        if ($active) $active->update(['resolved_at' => now()]);
        if ($severity === null) {
            if ($active) $this->create($device, $key, 'info', 'Rétablissement : '.$message);
            return;
        }
        $this->create($device, $key, $severity, $message);
    }

    private function create(Device $device, string $key, string $severity, string $message): void
    {
        if ($device->is_virtual) $message = '[SIMULATION] '.$message;
        $alert = Alert::create([
            'device_id' => $device->id, 'generation' => $device->monitor_generation ?? 1,
            'event_key' => $key, 'severity' => $severity,
            'message' => mb_substr($message, 0, 250),
            'resolved_at' => $severity === 'info' ? now() : null,
        ]);
        if (!$device->is_virtual) SendAlertNotification::dispatch($alert->id)->afterCommit();
    }

    public function threshold(Device $device, string $key, ?float $value, array $prefs, string $label, string $unit, ?string $eventKey = null): void
    {
        $eventKey ??= $key;
        if ($value === null) {
            $this->missing($device, $eventKey);
            return;
        }
        $severity = $value >= $prefs[$key.'_critical'] ? 'critical' : ($value >= $prefs[$key.'_warning'] ? 'warning' : null);
        $this->update($device, $eventKey, $severity, "{$device->name} — {$label} : ".round($value, 2)." {$unit}");
    }
}
