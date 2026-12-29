@if($device->is_virtual)
<span class="badge simulated">SIMULATION</span>
@endif

@if(!$device->is_virtual && (request('source')==='all' || request()->routeIs('devices.show')))<span class="badge">RÉEL</span>@endif
