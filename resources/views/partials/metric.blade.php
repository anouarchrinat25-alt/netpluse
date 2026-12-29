<div class="mini-metric"><small>{{ $label }}</small><strong @isset($live) data-live-value="{{ $live }}" data-unit="{{ $unit??'' }}" @endisset>{{ $value===null?'—':$value.($unit??'') }}</strong></div>
