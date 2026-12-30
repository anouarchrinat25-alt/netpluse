@extends('layouts.app')
@section('title',$editing?'Modifier un équipement':'Ajouter un équipement')
@section('content')
<div class="page-head"><div><h1>{{ $editing?'Modifier '.$device->name:'Ajouter un équipement' }}</h1><p>Configuration manuelle de la supervision ICMP et SNMP.</p></div><a class="btn btn-secondary" href="{{ $editing?route('devices.show',$device):route('devices.index') }}">Retour</a></div>
<form action="{{ $editing?route('devices.update',$device):route('devices.store') }}" method="post">@csrf @if($editing) @method('PUT') @endif
<div class="grid split"><section class="panel"><h2>Identification</h2><div class="form-grid section-gap">
<div class="field"><label for="name">Nom</label><input id="name" name="name" required maxlength="100" value="{{ old('name',$device->name) }}" placeholder="Routeur principal"></div>
<div class="field"><label for="ip_address">Adresse IP</label><input id="ip_address" name="ip_address" required value="{{ old('ip_address',$device->ip_address) }}" placeholder="192.168.1.1"></div>
<div class="field"><label for="type">Type</label><select id="type" name="type">@foreach(['router'=>'Routeur','switch'=>'Switch','server'=>'Serveur','pc'=>'Poste','firewall'=>'Pare-feu','other'=>'Autre'] as $v=>$label)<option value="{{ $v }}" @selected(old('type',$device->type)===$v)>{{ $label }}</option>@endforeach</select></div>
<div class="field"><label for="site">Site / emplacement</label><input id="site" name="site" maxlength="100" value="{{ old('site',$device->site) }}" placeholder="Salle réseau"></div>
<div class="field span-2"><label for="notes">Notes</label><textarea id="notes" name="notes" maxlength="2000">{{ old('notes',$device->notes) }}</textarea></div></div>
<hr class="rule"><h2>SNMPv2c</h2><div class="form-grid section-gap">
<label class="check span-2"><input type="hidden" name="snmp_enabled" value="0"><input id="snmp_enabled" type="checkbox" name="snmp_enabled" value="1" @checked(old('snmp_enabled',$device->snmp_enabled))> Activer la collecte SNMP en lecture seule</label>
<label class="check span-2"><input id="snmp_community" type="checkbox" name="snmp_community" value="public" @checked(old('snmp_community', $editing ? !empty($device->snmp_community) : true) && old('snmp_enabled', $device->snmp_enabled))> Utiliser la communauté par défaut (public)</label>
<div class="span-2"><small>Chiffrée dans la base. SNMPv2c n’est pas chiffré sur le réseau; utilisez un réseau de gestion isolé.</small></div></div>
</section><section class="panel"><h2>Supervision</h2><div class="form-grid section-gap"><div class="field span-2"><label for="poll_interval">Intervalle</label><select id="poll_interval" name="poll_interval"><option value="">Global ({{ $prefs['poll_interval'] }} s)</option>@foreach([2,5,10,15,30,60,300] as $n)<option value="{{ $n }}" @selected((string)old('poll_interval',$device->poll_interval)===(string)$n)>{{ $n===2?'2 s — Live':($n===5?'5 s — Live':$n.' s') }}</option>@endforeach</select><small>30 s par défaut pour les appareils réels (nouvelle installation). Le mode Live à 2 s est réservé aux petits laboratoires. La fréquence réelle dépend de la durée des sondes.</small></div><div class="field span-2"><label for="maintenance_until">Maintenance jusqu’au</label><input id="maintenance_until" type="datetime-local" name="maintenance_until" value="{{ old('maintenance_until',$device->maintenance_until?->format('Y-m-d\TH:i')) }}"><small>Les mesures continuent, les nouveaux événements sont silencieux tant que la maintenance est active. Laissez vide pour désactiver.</small></div></div><div class="rule"></div><p class="muted">Adresses autorisées par l’administrateur du serveur : {{ implode(', ',config('netpulse.allowed_cidrs')) }}.</p></section></div>
<section class="panel section-gap"><div class="panel-title"><h2>Seuils personnalisés</h2><small>Vide = réglage global</small></div>@include('partials.thresholds',['override'=>true])</section>
<div class="form-actions"><a class="btn btn-secondary" href="{{ route('devices.index') }}">Annuler</a><button type="submit" class="btn btn-primary">{{ $editing?'Enregistrer':'Ajouter et superviser' }}</button></div>
</form>
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var enabled = document.getElementById('snmp_enabled');
    var community = document.getElementById('snmp_community');
    if (!enabled || !community) return;
    function syncSnmp(fromToggle) {
        if (!enabled.checked) {
            community.checked = false;
            community.disabled = true;
        } else {
            community.disabled = false;
            if (fromToggle) community.checked = true;
        }
    }
    syncSnmp(false);
    enabled.addEventListener('change', function () { syncSnmp(true); });
});
</script>
@endpush
@endsection
