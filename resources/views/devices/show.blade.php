@extends('layouts.app')
@section('title',$device->name)
@section('content')
<div class="page-head"><div><div class="actions"><h1>{{ $device->name }}</h1>@include('partials.status',['state'=>$device->status,'live'=>$device->id]) @include('partials.simulation-badge',['device'=>$device])</div><p>{{ $device->ip_address }} · {{ strtoupper($device->type) }} · {{ $device->site??'Site non affecté' }}</p></div><div class="actions"><a class="btn btn-secondary" href="{{ route('devices.index',['source'=>$device->is_virtual?'virtual':'real']) }}">Retour</a>@if($admin)<form action="{{ route('devices.pollOne',$device) }}" method="post">@csrf<button class="btn btn-secondary">@include('partials.icon',['name'=>'refresh']) Vérifier</button></form><a class="btn btn-primary" href="{{ route('devices.edit',$device) }}">Modifier</a>@endif</div></div>
@if($device->is_virtual)
<section class="panel simulation-note">
<div><strong>Appareil virtuel · Données simulées</strong><p>Les mesures, le trafic et les incidents sont générés pour la démonstration. Aucun paquet réseau ni notification externe n’est envoyé.</p></div>
@if($admin)
<form action="{{ route('simulation.scenario',$device) }}" method="post" class="filters">@csrf
<div class="field"><label for="simulation_scenario">Scénario</label><select id="simulation_scenario" name="simulation_scenario">
@foreach(\App\Models\Device::SIMULATION_SCENARIOS as $value=>$label)
<option value="{{ $value }}" @selected($device->simulation_scenario===$value)>{{ $label }}</option>
@endforeach
</select></div><button class="btn btn-secondary">Appliquer</button></form>
@endif
</section>
@endif
<div data-live-region="device-freshness" class="quality-note">
@if($device->freshness(\App\Models\MonitorSetting::preferences())==='denied')
    <p class="flash error">Adresse hors périmètre autorisé. Aucune sonde n’est exécutée.</p>
@elseif($device->status==='stale')
    <p class="flash error">Mesure périmée : aucune donnée courante fiable. Vérifiez l’ordonnanceur, le worker et la file d’attente.</p>
@elseif($device->status==='unknown')
    <p class="muted">État inconnu : première mesure en attente ou sonde non interprétable.</p>
@else
    <p class="muted">État issu de la dernière mesure disponible, et non d’une surveillance continue.</p>
@endif
</div>
<div class="metric-strip" data-live-region="device-metrics">
@include('partials.metric',['label'=>'CPU','value'=>$device->cpu_usage,'unit'=>'%','live'=>$device->id.':cpu_usage'])
@include('partials.metric',['label'=>'RAM','value'=>$device->ram_usage,'unit'=>'%','live'=>$device->id.':ram_usage'])
@include('partials.metric',['label'=>'Latence moyenne','value'=>$device->latency_ms,'unit'=>' ms','live'=>$device->id.':latency_ms'])
@include('partials.metric',['label'=>$device->is_virtual?'Perte simulée':'Perte ICMP','value'=>$device->packet_loss,'unit'=>'%','live'=>$device->id.':packet_loss'])
@include('partials.metric',['label'=>'Jitter RTT','value'=>$device->jitter_ms,'unit'=>' ms','live'=>$device->id.':jitter_ms'])
@include('partials.metric',['label'=>'Disponibilité observée','value'=>$availability,'unit'=>'%'])
</div>
<div class="actions" data-live-region="device-history-count" style="justify-content:space-between;margin-bottom:14px"><small>Historique · {{ $known }} mesures d’état interprétables · Collecte cible : {{ $interval }} s{{ $interval<=5 ? ' (Live)' : '' }} · Dernier intervalle observé : {{ $device->observed_interval_seconds===null?'—':$device->observed_interval_seconds.' s' }}</small><div class="segmented">@foreach(['1m'=>'1 min','5m'=>'5 min','15m'=>'15 min','1h'=>'1 h','24h'=>'24 h','7d'=>'7 j','30d'=>'30 j'] as $key=>$label)<a class="{{ $period===$key?'selected':'' }}" href="{{ route('devices.show',[$device,'period'=>$key,'interface'=>$selected?->id]) }}">{{ $label }}</a>@endforeach</div></div>
<div class="grid two-col">
<section class="panel" data-live-region="device-cpu-chart"><div class="panel-title"><h2>CPU et RAM</h2><small>% · Échelle 0–100</small></div>@include('partials.chart',['data'=>$metrics,'series'=>[['key'=>'cpu_usage','label'=>'CPU','color'=>'#4b77f0'],['key'=>'ram_usage','label'=>'RAM','color'=>'#14a8b3']],'max'=>100,'revision'=>$device->last_checked_at?->toIso8601String(),'gap'=>in_array($period,['1m','5m'],true)?2:0])</section>
<section class="panel" data-live-region="device-latency-chart"><div class="panel-title"><h2>Latence et jitter</h2><small>ms</small></div>@include('partials.chart',['data'=>$metrics,'series'=>[['key'=>'latency_ms','label'=>'Latence','color'=>'#4b77f0'],['key'=>'jitter_ms','label'=>'Jitter','color'=>'#e29a42']],'revision'=>$device->last_checked_at?->toIso8601String(),'gap'=>in_array($period,['1m','5m'],true)?2:0])</section>
<section class="panel" data-live-region="device-loss-chart"><div class="panel-title"><h2>Perte de paquets</h2><small>%</small></div>@include('partials.chart',['data'=>$metrics,'series'=>[['key'=>'packet_loss','label'=>'Perte ICMP','color'=>'#e05c77']],'max'=>100,'revision'=>$device->last_checked_at?->toIso8601String(),'gap'=>in_array($period,['1m','5m'],true)?2:0])</section>
<section class="panel" data-live-region="device-info"><div class="panel-title"><h2>Informations</h2></div><div class="info-list"><div><span>Dernier contrôle</span><strong data-live-value="{{ $device->id }}:last_checked_human">{{ $device->last_checked_at?->diffForHumans()??'Jamais' }}</strong></div><div><span>Dernière mesure (heure serveur)</span><strong data-live-value="{{ $device->id }}:last_checked_display">{{ $device->last_checked_at?->format('d/m/Y H:i:s')??'—' }}</strong></div><div><span>{{ $device->is_virtual?'Source':'SNMP' }}</span><strong data-live-value="{{ $device->id }}:snmp_status">{{ $device->snmp_status }}</strong></div><div><span>{{ $device->is_virtual?'Progression simulation':'Uptime SNMP' }}</span><strong data-live-value="{{ $device->id }}:uptime">{{ $device->uptime??'—' }}</strong></div><div><span>Maintenance</span><strong>{{ $device->inMaintenance()?$device->maintenance_until->format('d/m/Y H:i'):'Non' }}</strong></div><div><span>Notes</span><strong>{{ $device->notes??'—' }}</strong></div></div></section>
</div>
<section class="panel section-gap" data-live-region="device-summary"><div class="panel-title"><h2>Statistiques de la période</h2><small>Mesures disponibles uniquement</small></div><div class="table-wrap"><table><thead><tr><th>Métrique</th><th>Min.</th><th>Moy.</th><th>Max.</th></tr></thead><tbody>@foreach(['cpu'=>'CPU','ram'=>'RAM','latency'=>'Latence'] as $k=>$label)<tr><td>{{ $label }}</td>@foreach(['min','avg','max'] as $s)<td>{{ $summary->{$s.'_'.$k}===null?'—':round($summary->{$s.'_'.$k},2).($k==='latency'?' ms':'%') }}</td>@endforeach</tr>@endforeach</tbody></table></div></section>
<section class="panel section-gap" data-live-region="device-interfaces"><div class="panel-title"><h2>Interfaces réseau</h2><small>{{ $device->is_virtual?'Trafic synthétique':'SNMP • Compteurs et débits' }}</small></div><div class="table-wrap"><table><thead><tr><th>Interface</th><th>État</th><th>Vitesse</th><th>Entrant</th><th>Sortant</th><th>Utilisation max.</th><th>Mesure</th></tr></thead><tbody>@forelse($interfaces as $i)<tr><td><a class="device-name" href="{{ route('devices.show',[$device,'period'=>$period,'interface'=>$i->id]) }}#traffic">{{ $i->name }}</a></td><td>@include('partials.status',['state'=>$i->status])</td><td>{{ $i->speed_bps?round($i->speed_bps/1e6,2).' Mb/s':'—' }}</td><td>{{ $i->in_bps===null?'—':round($i->in_bps/1e6,3).' Mb/s' }}</td><td>{{ $i->out_bps===null?'—':round($i->out_bps/1e6,3).' Mb/s' }}</td><td>{{ $i->speed_bps&&($i->in_bps!==null&&$i->out_bps!==null)?round(max($i->in_bps??0,$i->out_bps??0)/$i->speed_bps*100,1).'%':'—' }}</td><td>{{ $i->sampled_at?->diffForHumans()??'—' }}</td></tr>@empty<tr><td colspan="7" class="empty">{{ $device->is_virtual?'En attente de la première mesure simulée.':'Aucune interface SNMP disponible. Le débit nécessite deux mesures de compteurs valides.' }}</td></tr>@endforelse</tbody></table></div></section>
<div data-live-region="device-traffic">@if($selected)<section class="panel section-gap" id="traffic"><div class="panel-title"><h2>Trafic · {{ $selected->name }}</h2><small>Mb/s</small></div>@include('partials.chart',['data'=>$traffic,'series'=>[['key'=>'in_bps','label'=>'Entrant','color'=>'#14a8b3'],['key'=>'out_bps','label'=>'Sortant','color'=>'#4b77f0']],'scale'=>1000000,'revision'=>$selected->sampled_at?->toIso8601String(),'gap'=>in_array($period,['1m','5m'],true)?2:0])</section>@endif</div>
<section class="panel section-gap" data-live-region="device-state-history"><div class="panel-title"><h2>Historique des états</h2><small>200 dernières mesures de la période</small></div><div class="table-wrap" style="max-height:320px;overflow:auto"><table><thead><tr><th>Heure de mesure</th><th>État</th><th>Latence</th><th>{{ $device->is_virtual?'Perte simulée':'Perte ICMP' }}</th></tr></thead><tbody>@forelse($stateHistory as $m)<tr><td>{{ $m->measured_at->format('d/m/Y H:i:s') }}</td><td>@include('partials.status',['state'=>$m->status])</td><td>{{ $m->latency_ms===null?'—':$m->latency_ms.' ms' }}</td><td>{{ $m->packet_loss===null?'—':$m->packet_loss.'%' }}</td></tr>@empty<tr><td colspan="4" class="empty">Aucun état mesuré dans cette période.</td></tr>@endforelse</tbody></table></div></section>
<section class="panel section-gap" data-live-region="device-events"><div class="panel-title"><h2>Événements récents</h2><a href="{{ route('alerts.index',['source'=>$device->is_virtual?'virtual':'real']) }}">Journal complet</a></div>@forelse($alerts as $a)<div class="compact-row"><span class="badge {{ $a->severity }}">{{ strtoupper($a->severity) }}</span><div><p>{{ $a->message }}</p><small>{{ $a->created_at->format('d/m/Y H:i') }}</small></div><small>{{ $a->resolved_at?'Résolu':($a->severity==='info'?'Info':'Actif') }}</small></div>@empty<div class="empty">Aucun événement.</div>@endforelse</section>
@if($admin)<div class="form-actions"><form method="post" data-confirm="Supprimer cet équipement et son historique ?" action="{{ route('devices.destroy',$device) }}">@csrf @method('DELETE')<button class="btn btn-danger">Supprimer l’équipement</button></form></div>@endif
@if($archivedGenerations->isNotEmpty())
<section class="panel section-gap"><h2>Anciennes identités IP</h2><p class="muted">Les anciennes mesures sont conservées dans la base selon la rétention, mais exclues des graphiques et rapports de cette adresse.</p>
@foreach($archivedGenerations as $identity)<div class="compact-row"><code>{{ $identity->ip_address }}</code><small>Jusqu’au {{ $identity->ended_at }}</small></div>@endforeach
</section>
@endif
@endsection
