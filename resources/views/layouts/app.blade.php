<!doctype html>
<html lang="fr" data-theme="light">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>@yield('title','NetPulse') · NetPulse</title>
<script>try{document.documentElement.dataset.theme=localStorage.getItem('np-theme')==='dark'?'dark':'light'}catch(e){}</script>
<link rel="stylesheet" href="{{ asset('assets/netpulse.css').'?v=2.4.0' }}">
<link rel="icon" href="{{ asset('assets/logo.svg') }}" type="image/svg+xml">
</head>
@php
    $livePage=request()->routeIs('dashboard','devices.index','devices.show','topology.index','alerts.index','simulation.index','discovery.index');
    $liveSource=request()->routeIs('simulation.index')?'virtual':(request()->routeIs('devices.show')?($device->is_virtual?'virtual':'real'):\App\Models\Device::sourceValue(request('source')));
@endphp
<body data-status-url="{{ $livePage?route('devices.status',['source'=>$liveSource,'device'=>request()->routeIs('devices.show')?$device->id:null]):'' }}" data-live-page="{{ request()->route()->getName() }}">
@php($admin=auth()->user()->role==='admin')
<aside class="sidebar glass" id="sidebar">
    <a class="brand" href="{{ route('dashboard') }}"><span class="brand-logo"><img src="{{ asset('assets/logo.svg') }}" alt=""></span><span>Net<span class="brand-accent">Pulse</span><small>NETWORK OPERATIONS</small></span></a>
    <nav>
        <div class="nav-label">SUPERVISION</div>
        @foreach([['dashboard','dashboard','Vue d’ensemble'],['devices.index','devices','Équipements'],['topology.index','topology','Topologie'],['alerts.index','alerts','Alertes']] as [$r,$icon,$label])
        <a class="nav-link {{ request()->routeIs(explode('.',$r)[0].'*')?'active':'' }}" href="{{ route($r) }}">@include('partials.icon',['name'=>$icon])<span>{{ $label }}</span></a>
        @endforeach
        <div class="nav-label">ANALYSE</div>
        <a class="nav-link {{ request()->routeIs('reports.*')?'active':'' }}" href="{{ route('reports.index') }}">@include('partials.icon',['name'=>'reports']) Rapports</a>
        @if($admin)
        <div class="nav-label">OUTILS & ADMINISTRATION</div>
        <a class="nav-link {{ request()->routeIs('simulation.*')?'active':'' }}" href="{{ route('simulation.index') }}">@include('partials.icon',['name'=>'activity']) Mode Simulation</a>
        <a class="nav-link {{ request()->routeIs('discovery.*')?'active':'' }}" href="{{ route('discovery.index') }}">@include('partials.icon',['name'=>'discovery']) Découverte réseau</a>
        <a class="nav-link {{ request()->routeIs('settings.*')?'active':'' }}" href="{{ route('settings.index') }}">@include('partials.icon',['name'=>'settings']) Paramètres</a>
        <a class="nav-link {{ request()->routeIs('users.*')?'active':'' }}" href="{{ route('users.index') }}">@include('partials.icon',['name'=>'users']) Utilisateurs</a>
        @endif
        <a class="nav-link {{ request()->routeIs('about')?'active':'' }}" href="{{ route('about') }}">@include('partials.icon',['name'=>'info']) À propos</a>
    </nav>
    <div class="sidebar-foot"><span class="status-dot up"></span> NetPulse <span class="version">V{{ config('netpulse.version') }}</span></div>
</aside>
<div class="shell">
    <header class="topbar glass">
        <div class="topbar-left"><button class="icon-button mobile-menu" id="menu-toggle" aria-label="Menu">@include('partials.icon',['name'=>'menu'])</button><span class="breadcrumb">NetPulse <span>/</span> @yield('title','Supervision')</span></div>
        <div class="top-actions">
            @if($livePage)<span class="connection-indicator"><span class="status-dot unknown" id="connection-dot"></span><span id="connection-text" role="status">Connexion…</span></span>@endif
            <button class="icon-button" id="theme-toggle" type="button" title="Changer de thème" aria-label="Changer de thème">@include('partials.icon',['name'=>'sun'])</button>
            <details class="account-menu"><summary><span class="avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name,0,2)) }}</span><span class="account-name">{{ auth()->user()->name }}<small>{{ $admin?'Administrateur':'Observateur' }}</small></span></summary><div class="account-pop glass"><a href="{{ route('account') }}">Mon compte</a><form method="post" action="{{ route('logout') }}">@csrf<button class="btn btn-soft full" type="submit">Déconnexion</button></form></div></details>
        </div>
    </header>
    <main class="main">
        @if(session('success'))<div class="flash success" role="status">{{ session('success') }}</div>@endif
        @if($errors->any())<div class="flash error" role="alert"><strong>Vérifiez les informations.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @if($livePage)<div id="live-error" class="flash error" role="status" hidden>Actualisation interrompue. Les dernières valeurs affichées ne sont plus garanties à jour.</div>@endif
        @yield('content')
        <footer class="main-footer"><span>NetPulse V{{ config('netpulse.version') }} · Supervision réseau</span><span>ICMP / SNMP @if($livePage && !request()->routeIs('discovery.index')) • Dernier passage ordonnanceur <span id="scheduler-time">—</span> · Dernière activité worker <span id="worker-time">—</span> · Interface <span id="sync-time">—</span>@endif</span></footer>
    </main>
</div>
<script src="{{ asset('assets/netpulse.js').'?v=2.4.0' }}" defer></script>
@stack('scripts')
</body></html>
