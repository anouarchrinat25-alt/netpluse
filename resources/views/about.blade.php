@extends('layouts.app')
@section('title','À propos')
@section('content')
<div class="page-head"><div><h1>À propos de NetPulse</h1><p>Projet universitaire de supervision réseau</p></div><span class="badge">Version {{ config('netpulse.version') }}</span></div>

<section class="panel about-intro">
    <div>
        <div class="brand" style="padding:0"><span class="brand-logo"><img src="{{ asset('assets/logo.svg') }}" alt=""></span><span>Net<span class="brand-accent">Pulse</span></span></div>
        <h2>Présentation de NetPulse</h2>
        <p>NetPulse centralise la supervision des équipements d’un réseau dans une seule interface. Il permet de vérifier leur accessibilité, de suivre leurs performances et d’identifier les incidents sans consulter chaque appareil séparément.</p>
        <p class="section-gap">Conçu pour les petits réseaux et les laboratoires pédagogiques, il associe des mesures réelles à un environnement de simulation distinct pour les démonstrations.</p>
    </div>
    <div class="about-objectives">
        <h2>Objectifs du projet</h2>
        <ul>
            <li>Centraliser la supervision des équipements réseau.</li>
            <li>Détecter les incidents et les problèmes de connexion.</li>
            <li>Suivre les performances des équipements.</li>
            <li>Faciliter l’analyse avec les historiques et rapports.</li>
            <li>Permettre des démonstrations en mode Simulation.</li>
        </ul>
    </div>
</section>

<section class="panel section-gap">
    <div class="panel-title"><h2>Fonctionnalités principales</h2></div>
    <div class="about-feature-grid">
        @foreach([
            ['devices','Inventaire & supervision','Gestion des équipements et suivi de leur état, de leur charge et de la qualité de connexion.'],
            ['activity','Historique des mesures','Graphiques des performances et du trafic selon une période choisie.'],
            ['alerts','Alertes & maintenance','Détection des seuils, suivi des incidents et notifications configurables.'],
            ['topology','Topologie & découverte','Carte logique interactive et recherche d’hôtes sur un réseau autorisé.'],
            ['reports','Rapports','Export PDF et CSV pour examiner les mesures et événements.'],
            ['monitor','Mode Simulation','Scénarios virtuels isolés de la collecte et des notifications réelles.'],
        ] as [$icon,$title,$description])
        <article class="about-feature"><span class="metric-icon">@include('partials.icon',['name'=>$icon])</span><h3>{{ $title }}</h3><p>{{ $description }}</p></article>
        @endforeach
    </div>
</section>

<section class="panel section-gap">
    <div class="panel-title"><h2>Comment fonctionne NetPulse ?</h2></div>
    <div class="about-flow" aria-label="Chaîne de supervision">
        @foreach([
            ['devices','Équipements réseau','Routeurs, postes et serveurs'],
            ['discovery','Collecte ICMP / SNMP','Sondes et compteurs'],
            ['activity','Traitement','Calculs et seuils'],
            ['devices','Base de données','Stockage des mesures'],
            ['dashboard','Interface','Tableau de bord, historiques et alertes'],
        ] as [$icon,$title,$description])
        <div class="about-flow-step"><span class="metric-icon">@include('partials.icon',['name'=>$icon])</span><h3>{{ $title }}</h3><small>{{ $description }}</small></div>
        @endforeach
    </div>
    <p class="muted section-gap">Le scheduler planifie les collectes et le worker les exécute en arrière-plan. Les résultats sont des échantillons périodiques ; leur fréquence réelle dépend du matériel et de la charge.</p>
</section>

<section class="panel section-gap">
    <div class="panel-title"><h2>Technologies utilisées</h2></div>
    <div class="tech-list"><span class="badge">Laravel 13</span><span class="badge">PHP 8.3+</span><span class="badge">Blade</span><span class="badge">CSS / JavaScript</span><span class="badge">ICMP</span><span class="badge">SNMPv2c</span><span class="badge">SQLite / MySQL</span></div>
</section>

<div class="section-gap">
<section class="panel">
    <div class="panel-title"><h2>Équipe de développement</h2></div>
    <div class="team-grid about-team-grid">
        <article class="team-card about-team-card">
            <div class="team-identity"><div class="avatar" aria-hidden="true">AM</div><div><h3>Anas Mehdaoui</h3><small>Co-développeur du projet</small></div></div>
            <a class="btn btn-linkedin" href="https://www.linkedin.com/in/mehdaoui-anas/" target="_blank" rel="noopener noreferrer" aria-label="LinkedIn d’Anas Mehdaoui (nouvel onglet)"><span class="linkedin-mark" aria-hidden="true">in</span> LinkedIn <span class="linkedin-arrow" aria-hidden="true">↗</span></a>
        </article>
        <article class="team-card about-team-card">
            <div class="team-identity"><div class="avatar" aria-hidden="true">AC</div><div><h3>Anouar Chrinat</h3><small>Co-développeur du projet</small></div></div>
            <a class="btn btn-linkedin" href="https://www.linkedin.com/in/anouar-chrinat-6b05b6400/" target="_blank" rel="noopener noreferrer" aria-label="LinkedIn d’Anouar Chrinat (nouvel onglet)"><span class="linkedin-mark" aria-hidden="true">in</span> LinkedIn <span class="linkedin-arrow" aria-hidden="true">↗</span></a>
        </article>
    </div>
</section>
</div>
<section class="panel section-gap about-future">
    <div class="panel-title"><h2>Perspectives d’évolution</h2></div>
    <p>Les améliorations suivantes ne sont pas encore implémentées :</p>
    <ul><li>Prise en charge sécurisée de SNMPv3.</li><li>Validation sur davantage de constructeurs et d’équipements.</li><li>Optimisation des collectes et du stockage à plus grande échelle.</li></ul>
    <p class="muted">NetPulse doit être utilisé uniquement sur des réseaux autorisés. Les métriques SNMP dépendent des capacités et de la configuration de chaque appareil.</p>
</section>
@endsection
