<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\Device;
use App\Services\NetworkMonitorService;
use Illuminate\Http\Request;

class DeviceController extends Controller
{
    public function index()
    {
        $devices = Device::latest()->get();
        $alerts = Alert::latest()->take(10)->get();
        $snmpEnabled = function_exists('snmp2_get');

        return view('devices.index', compact('devices', 'alerts', 'snmpEnabled'));
    }

    public function status()
    {
        $devices = Device::latest()->get()->map(function (Device $device) {
            return [
                'id' => $device->id,
                'name' => $device->name,
                'ip_address' => $device->ip_address,
                'type' => $device->type,
                'status' => $device->status,
                'latency_ms' => $device->latency_ms,
                'cpu_usage' => $device->cpu_usage,
                'ram_usage' => $device->ram_usage,
                'uptime' => $device->uptime,
                'last_checked_human' => $device->last_checked_at ? $device->last_checked_at->diffForHumans() : 'Jamais',
                'delete_url' => route('devices.destroy', $device),
            ];
        });

        $alerts = Alert::latest()->take(10)->get()->map(function (Alert $alert) {
            return [
                'id' => $alert->id,
                'severity' => $alert->severity,
                'message' => $alert->message,
                'created_human' => $alert->created_at->diffForHumans(),
            ];
        });

        return response()->json([
            'devices' => $devices,
            'alerts' => $alerts,
            'stats' => [
                'total' => $devices->count(),
                'up' => $devices->where('status', 'up')->count(),
                'down' => $devices->where('status', 'down')->count(),
            ],
        ]);
    }

    public function store(Request $request, NetworkMonitorService $monitor)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'ip_address' => 'required|ip|unique:devices,ip_address',
            'type' => 'required|in:router,switch,server',
            'snmp_community' => 'required|string|max:50',
        ]);

        $device = Device::create($validated);
        $monitor->pollDevice($device);

        return redirect()->route('devices.index')
            ->with('success', 'Équipement ajouté et supervisé.');
    }

    public function poll(NetworkMonitorService $monitor)
    {
        $count = $monitor->pollAll();

        return redirect()->route('devices.index')
            ->with('success', "Scan terminé ({$count} équipement(s) mis à jour).");
    }

    public function destroy(Device $device)
    {
        $device->delete();

        return redirect()->route('devices.index')
            ->with('success', 'Équipement supprimé.');
    }

    public function clearAlerts()
    {
        Alert::query()->delete();

        return redirect()->route('devices.index')
            ->with('success', 'Journal des alertes vidé.');
    }
}
