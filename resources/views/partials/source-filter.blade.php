<div class="field"><label for="source">Source</label><select name="source" id="source">
@foreach(['real'=>'Équipements réels','virtual'=>'Simulation uniquement','all'=>'Tous (réels + simulés)'] as $value=>$name)
<option value="{{ $value }}" @selected(\App\Models\Device::sourceValue(request('source'))===$value)>{{ $name }}</option>
@endforeach
</select></div>
