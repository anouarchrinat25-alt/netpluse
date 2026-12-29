@extends('layouts.app')
@section('title','Vue d’ensemble')
@section('content')
<div class="page-head dashboard-head">
    <div class="dashboard-heading"><h1>Vue d’ensemble</h1><p>État de vos équipements et performances du réseau.</p></div>
    @if($admin)
    <div class="actions dashboard-actions">
        <a class="btn btn-secondary" href="{{ route('simulation.index') }}">@include('partials.icon',['name'=>'activity']) Simulation</a>
        <form method="post" action="{{ route('devices.poll') }}">@csrf<input type="hidden" name="source" value="{{ $source }}"><button class="btn btn-secondary">@include('partials.icon',['name'=>'refresh']) Vérifier</button></form>
        <a class="btn btn-primary" href="{{ route('devices.create') }}">@include('partials.icon',['name'=>'plus']) Ajouter un équipement</a>
    </div>
    @endif
</div>
@if($source==='all')<p class="flash" role="status">Vue mixte : les indicateurs combinent données réelles et simulées. Sélectionnez une source pour une analyse distincte.</p>@endif
<section class="panel dashboard-toolbar" aria-label="Filtres et sources">
    <form method="get" class="filters dashboard-filters">
        @include('partials.source-filter')
        <div class="field"><label for="dashboard-days">Période des alertes</label>
            <select name="days" id="dashboard-days">
                <option value="1" @selected($days===1)>Aujourd’hui</option>
                <option value="7" @selected($days===7)>7 derniers jours</option>
                <option value="30" @selected($days===30)>30 derniers jours</option>
            </select>
        </div>
        <button class="btn btn-secondary" type="submit">Appliquer</button>
    </form>
    <div class="dashboard-source-summary" data-live-region="dashboard-source">
        <small>Équipements affichés</small>
        <div class="dashboard-source-counts">
            <span class="dashboard-source-real"><strong data-stat="real">{{ $stats['real'] }}</strong> réels</span>
            <span class="badge simulated"><strong data-stat="virtual">{{ $stats['virtual'] }}</strong> simulés</span>
        </div>
        @if($source==='all')
            <small>Réels : <b data-stat="real_health">{{ $stats['real_health']===null?'—':$stats['real_health'].' %' }}</b> accessibles · <b data-stat="real_alerts">{{ $stats['real_alerts'] }}</b> alertes</small>
            <small>Simulés : <b data-stat="virtual_health">{{ $stats['virtual_health']===null?'—':$stats['virtual_health'].' %' }}</b> accessibles · <b data-stat="virtual_alerts">{{ $stats['virtual_alerts'] }}</b> alertes</small>
        @endif
    </div>
</section>
<p class="muted quality-note"><span data-stat="stale">{{ $stats['stale'] }}</span> mesure(s) périmée(s) ou hors périmètre · exclues des états connus.</p>
<div class="grid kpi-grid" data-live-region="dashboard-kpis">
@foreach([['total','Équipements','devices','', 'Enregistrés dans NetPulse'],['health','Accessibilité','shield','success','Parmi les états récents connus'],['active_alerts','Alertes actives','alerts','danger','Incidents non résolus'],['down','Hors ligne','activity','warning','Ne répondent pas à la supervision']] as [$key,$label,$ico,$style,$note])
<div class="panel kpi"><div class="kpi-top"><span class="metric-icon {{ $style }}">@include('partials.icon',['name'=>$ico])</span>{{ $label }}</div><div class="kpi-value {{ $style==='danger'?'text-danger':($style==='success'?'text-success':'') }}" data-stat="{{ $key }}">{{ $stats[$key]===null?'—':$stats[$key].($key==='health'?' %':'') }}</div><div class="kpi-note">{{ $note }}</div></div>
@endforeach
</div>
<section class="panel" id="dashboard-sites" data-live-region="dashboard-sites"><div class="panel-title"><h2>@include('partials.icon',['name'=>'topology']) État des sites</h2><a href="{{ route('devices.index',['source'=>$source]) }}">Inventaire →</a></div>
@if($sites->isEmpty())<div class="empty">Aucun site enregistré. Ajoutez un équipement et attribuez-lui un site.</div>@else<div class="site-grid">@foreach($sites as $site)<div class="site-card"><div class="site-name"><span><span class="status-dot {{ $site['health']===null?'unknown':($site['down']?'down':'up') }}"></span> {{ $site['name'] }}</span><span>{{ $site['health']===null?'—':$site['health'].'%' }}</span></div><div class="site-meta"><span>{{ $site['total'] }} appareils</span><span class="text-success">{{ $site['up'] }} accessibles</span><span class="text-danger">{{ $site['down'] }} hors ligne</span></div><div class="site-bar"><span style="width:{{ $site['health']??0 }}%"></span></div></div>@endforeach</div>@endif
</section>
<div class="grid dashboard-charts section-gap">
<section class="panel" data-live-region="dashboard-states"><div class="panel-title"><h2>@include('partials.icon',['name'=>'activity']) États des équipements</h2></div>
@php($total=max(1,$stats['total']))
<div class="donut-layout"><div class="donut" id="status-donut" style="--up:{{ $stats['up']/$total*100 }}%;--degraded:{{ ($stats['up']+$stats['degraded'])/$total*100 }}%;--down:{{ ($stats['up']+$stats['degraded']+$stats['down'])/$total*100 }}%"><div class="donut-center"><strong data-stat="total">{{ $stats['total'] }}</strong><small>Équipements</small></div></div><div class="legend">@foreach(['up'=>'En ligne','degraded'=>'Dégradé','down'=>'Hors ligne','unknown'=>'Inconnu','stale'=>'Mesure périmée'] as $state=>$label)<div><i class="status-dot {{ $state }}"></i>{{ $label }} <b data-stat="{{ $state }}">{{ $stats[$state] }}</b></div>@endforeach</div></div></section>
<section class="panel" id="dashboard-trend" data-live-region="dashboard-trend"><div class="panel-title"><h2>@include('partials.icon',['name'=>'alerts']) Tendance des alertes</h2><small>{{ $days }} j</small></div>@include('partials.chart',['data'=>$trend,'series'=>[['key'=>'critical','label'=>'Critiques','color'=>'#e35c71'],['key'=>'warning','label'=>'Avertissements','color'=>'#d99b3d']],'title'=>'Alertes par jour'])</section>
<section class="panel" id="dashboard-cpu" data-live-region="dashboard-cpu"><div class="panel-title"><h2>@include('partials.icon',['name'=>'activity']) CPU les plus élevés</h2></div><div class="cpu-list" id="top-cpu">@forelse($topCpu as $d)<div class="cpu-row"><a href="{{ route('devices.show',$d) }}">{{ $d->name }} @include('partials.simulation-badge',['device'=>$d])<small>{{ $d->ip_address }}</small></a><div class="cpu-value {{ $d->cpu_usage>=85?'text-danger':'' }}">{{ $d->cpu_usage }}%</div><div class="bar span-2"><span class="{{ $d->cpu_usage>=85?'bad':($d->cpu_usage>=65?'warn':'') }}" style="width:{{ min(100,$d->cpu_usage) }}%"></span></div></div>@empty<div class="empty">Aucune mesure CPU disponible.</div>@endforelse</div></section>
</div>
<div class="grid split section-gap">
<section class="panel" data-live-region="dashboard-devices"><div class="panel-title"><h2>@include('partials.icon',['name'=>'devices']) Équipements (ordre alphabétique)</h2><a href="{{ route('devices.index',['source'=>$source]) }}">Tout afficher →</a></div><div class="table-wrap"><table><thead><tr><th>Équipement</th><th>État</th><th>Latence</th><th>CPU / RAM</th></tr></thead><tbody>@forelse($devices->take(8) as $d)<tr><td><a class="device-name" href="{{ route('devices.show',$d) }}">{{ $d->name }}</a> @include('partials.simulation-badge',['device'=>$d])<br><small>{{ $d->ip_address }}</small></td><td>@include('partials.status',['state'=>$d->status,'live'=>$d->id])</td><td data-live-value="{{ $d->id }}:latency_ms" data-unit=" ms">{{ $d->latency_ms===null?'—':$d->latency_ms.' ms' }}</td><td><span data-live-value="{{ $d->id }}:cpu_usage" data-unit="%">{{ $d->cpu_usage===null?'—':$d->cpu_usage.'%' }}</span> / <span data-live-value="{{ $d->id }}:ram_usage" data-unit="%">{{ $d->ram_usage===null?'—':$d->ram_usage.'%' }}</span></td></tr>@empty<tr><td colspan="4" class="empty">Aucun équipement à superviser.</td></tr>@endforelse</tbody></table></div></section>
<section class="panel" id="dashboard-alerts" data-live-region="dashboard-alerts"><div class="panel-title"><h2>@include('partials.icon',['name'=>'alerts']) Alertes récentes</h2><a href="{{ route('alerts.index',['source'=>$source]) }}">Journal →</a></div><div class="compact-list">@forelse($alerts as $a)<div class="compact-row"><span class="badge {{ $a->severity }}">{{ strtoupper($a->severity) }}</span><div><p>{{ $a->message }}</p><small>{{ $a->created_at->diffForHumans() }}</small></div></div>@empty<div class="empty">Aucune alerte enregistrée.</div>@endforelse</div></section>
</div>
@endsection
