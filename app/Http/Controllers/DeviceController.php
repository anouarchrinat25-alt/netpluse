<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Services\NetworkMonitorService;
use Illuminate\Http\Request;

class DeviceController extends Controller
{
    public function index()
    {
        $devices = Device::latest()->get();
        return view('devices.index', compact('devices'));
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
}
