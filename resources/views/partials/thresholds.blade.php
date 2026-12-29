<div class="form-grid">
@foreach(['cpu'=>['CPU (%)',100],'ram'=>['RAM (%)',100],'latency'=>['Latence (ms)',10000],'loss'=>['Perte de paquets (%)',100],'jitter'=>['Jitter (ms)',10000],'bandwidth'=>['Utilisation interface (%)',100]] as $key=>[$label,$max])
@foreach(['warning'=>'Avertissement','critical'=>'Critique'] as $level=>$levelLabel)
@php($k=$key.'_'.$level)
<div class="field"><label for="threshold-{{ $k }}">{{ $label }} · {{ $levelLabel }}</label><input id="threshold-{{ $k }}" name="{{ ($override??false)?'thresholds['.$k.']':$k }}" type="number" min="1" max="{{ $max }}" step="any" value="{{ old(($override??false)?'thresholds.'.$k:$k,($override??false)?($device->thresholds[$k]??''):$prefs[$k]) }}" @if($override??false) placeholder="Global : {{ $prefs[$k] }}" @else required @endif></div>
@endforeach
@endforeach
</div>
