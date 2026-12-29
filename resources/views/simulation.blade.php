@extends('layouts.app')
@section('title','Mode Simulation')
@section('content')
<div class="page-head"><div><h1>Mode Simulation</h1><p>Testez NetPulse avec un laboratoire virtuel, sans configurer de matériel ni SNMP.</p></div><a class="btn btn-secondary" href="{{ route('dashboard',['source'=>'virtual']) }}">Tableau de bord démo</a></div>
<section class="panel simulation-hero">
    <div class="simulation-intro">
        <span class="badge simulated">SIMULATION</span>
        <h2>Testez NetPulse sans équipement réel</h2>
        <p>Pas besoin d’un deuxième PC ni de configurer SNMP. Lancez un réseau virtuel et observez les variations de CPU, RAM, latence et trafic en direct, avec des incidents simulés.</p>
        <div class="actions simulation-hero-actions">
            <form action="{{ route('simulation.demo') }}" method="post">@csrf<button type="submit" class="btn btn-primary">@include('partials.icon',['name'=>'plus']) Générer le réseau démo</button></form>
            <a class="btn btn-secondary" href="{{ route('topology.index',['source'=>'virtual']) }}">Voir la topologie</a>
        </div>
    </div>
    <div class="simulation-preview" role="img" aria-label="Réseau de démonstration : un routeur relié à un switch, lui-même relié à un serveur et à un poste">
        <div class="sim-preview-tree" aria-hidden="true">
            <div class="sim-preview-parent"><span class="sim-preview-node">@include('partials.icon',['name'=>'topology']) Routeur</span></div>
            <div class="sim-preview-stem"></div>
            <div class="sim-preview-parent"><span class="sim-preview-node">@include('partials.icon',['name'=>'switch']) Switch</span></div>
            <div class="sim-preview-branches"></div>
            <div class="sim-preview-leaf"><span class="sim-preview-node">@include('partials.icon',['name'=>'devices']) Serveur</span></div>
            <div class="sim-preview-leaf"><span class="sim-preview-node">@include('partials.icon',['name'=>'monitor']) Poste</span></div>
        </div>
    </div>
</section>
<div class="grid two-col section-gap">
<section class="panel">
    <div class="panel-title"><h2>{{ $editing?'Modifier l’appareil virtuel':'Ajouter un appareil virtuel' }}</h2></div>
    <form class="login-form" action="{{ $editing?route('simulation.update',$editing):route('simulation.store') }}" method="post">
        @csrf
        @if($editing) @method('PUT') @endif
        <div class="field"><label for="name">Nom</label><input id="name" name="name" required maxlength="100" placeholder="Ex. Serveur Web virtuel" value="{{ old('name',$editing?->name) }}"></div>
        <div class="grid two-col"><div class="field"><label for="type">Type</label><select id="type" name="type">
            @foreach($types as $key=>$label)<option value="{{ $key }}" @selected(old('type',$editing?->type??'pc')===$key)>{{ $label }}</option>@endforeach
        </select></div><div class="field"><label for="site">Site</label><input id="site" name="site" maxlength="100" value="{{ old('site',$editing?->site??'Laboratoire virtuel') }}"></div></div>
        <div class="field"><label for="simulation_scenario">Scénario</label><select id="simulation_scenario" name="simulation_scenario">
            @foreach($scenarios as $key=>$label)<option value="{{ $key }}" @selected(old('simulation_scenario',$editing?->simulation_scenario??'auto')===$key)>{{ $label }}</option>@endforeach
        </select></div>
        <div class="field"><label for="poll_interval">Intervalle de collecte</label><select id="poll_interval" name="poll_interval">
            @foreach([2,5,10,15,30,60,300] as $seconds)<option value="{{ $seconds }}" @selected((int)old('poll_interval',$editing?->poll_interval??2)===$seconds)>{{ $seconds }} s{{ $seconds<=5?' — Live':'' }}</option>@endforeach
        </select></div>
        <small>L’adresse IP de démonstration est attribuée automatiquement. Elle n’est jamais interrogée.</small>
        <div class="actions"><button class="btn btn-primary">{{ $editing?'Enregistrer':'Créer l’appareil virtuel' }}</button>
        @if($editing)<a class="btn btn-secondary" href="{{ route('simulation.index') }}">Annuler</a>@endif</div>
    </form>
</section>
<section class="panel"><div class="panel-title"><h2>Scénarios de test</h2></div>
<div class="info-list simulation-scenarios">
    <div><span>Automatique</span><strong>Cycle normal → saturation → réseau dégradé → hors ligne → normal</strong></div>
    <div><span><i class="status-dot up"></i> Normal</span><strong>CPU, RAM, latence et trafic variables</strong></div>
    <div><span><i class="status-dot degraded"></i> Saturation</span><strong>CPU et RAM élevés · Alertes de seuil</strong></div>
    <div><span><i class="status-dot degraded"></i> Réseau dégradé</span><strong>Latence, jitter et pertes élevés</strong></div>
    <div><span><i class="status-dot down"></i> Hors ligne</span><strong>DOWN · Perte de 100 %</strong></div>
</div>
<p class="muted section-gap">Les mesures sont synthétiques et portent le badge SIMULATION. Les alertes apparaissent dans le journal mais ne déclenchent aucun e-mail ni message Telegram.</p>
</section>
</div>
<section class="panel section-gap">
    <div class="panel-title"><h2>Laboratoire virtuel</h2><form action="{{ route('simulation.clear') }}" method="post" data-confirm="Supprimer uniquement tous les appareils virtuels et leur historique ? Les équipements réels seront conservés.">@csrf @method('DELETE')<button class="btn btn-secondary btn-sm" @disabled($devices->isEmpty())>Vider le laboratoire</button></form></div>
    <div data-live-region="simulation-inventory"><small>{{ $devices->count() }} / 30 appareils virtuels</small><div class="table-wrap"><table><thead><tr><th>Appareil</th><th>Scénario</th><th>État</th><th>CPU</th><th>RAM</th><th>Latence</th><th>Dernier contrôle</th><th>Actions</th></tr></thead><tbody>
        @forelse($devices as $d)
        <tr><td><a class="device-name" href="{{ route('devices.show',$d) }}">{{ $d->name }}</a> @include('partials.simulation-badge',['device'=>$d])<br><small>{{ $d->ip_address }} · {{ $types[$d->type]??$d->type }}</small></td><td>{{ $scenarios[$d->simulation_scenario]??$d->simulation_scenario }}</td><td>@include('partials.status',['state'=>$d->status,'live'=>$d->id])</td><td data-live-value="{{ $d->id }}:cpu_usage" data-unit="%">{{ $d->cpu_usage===null?'—':$d->cpu_usage.'%' }}</td><td data-live-value="{{ $d->id }}:ram_usage" data-unit="%">{{ $d->ram_usage===null?'—':$d->ram_usage.'%' }}</td><td data-live-value="{{ $d->id }}:latency_ms" data-unit=" ms">{{ $d->latency_ms===null?'—':$d->latency_ms.' ms' }}</td><td data-live-value="{{ $d->id }}:last_checked_human">{{ $d->last_checked_at?->diffForHumans()??'Jamais' }}</td><td><div class="actions"><a class="btn btn-soft btn-sm" href="{{ route('devices.show',$d) }}">Détails</a><a class="btn btn-soft btn-sm" href="{{ route('simulation.index',['edit'=>$d->id]) }}">Modifier</a></div></td></tr>
        @empty
        <tr><td colspan="8" class="empty">Ajoutez votre premier appareil virtuel ou générez le réseau démo.</td></tr>
        @endforelse
    </tbody></table></div></div>
</section>
@endsection
