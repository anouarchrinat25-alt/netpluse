@php($state=$state??'unknown')
<span class="badge {{ in_array($state,['up','down','degraded','unknown','stale'])?$state:'unknown' }}" @isset($live) data-live-status="{{ $live }}" @endisset><span class="status-dot {{ $state }}"></span>{{ ['up'=>'EN LIGNE','down'=>'HORS LIGNE','degraded'=>'DÉGRADÉ','unknown'=>'INCONNU','stale'=>'PÉRIMÉ'][$state]??'INCONNU' }}</span>
