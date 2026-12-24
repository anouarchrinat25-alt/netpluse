<?php

namespace App\Http\Controllers;

use App\Models\Device;
use Illuminate\Http\Request;

class DeviceController extends Controller
{
    public function index()
    {
        $devices = Device::latest()->get();
        return view('devices.index', compact('devices'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'ip_address' => 'required|ip|unique:devices,ip_address',
            'type' => 'required|in:router,switch,server',
            'snmp_community' => 'required|string|max:50',
        ]);

        Device::create($validated);

        return redirect()->route('devices.index')
            ->with('success', 'Équipement ajouté avec succès.');
    }

    public function destroy(Device $device)
    {
        $device->delete();

        return redirect()->route('devices.index')
            ->with('success', 'Équipement supprimé.');
    }
}