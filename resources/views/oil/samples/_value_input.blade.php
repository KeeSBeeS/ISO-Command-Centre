@php($unit = \App\Oil\Parameters::unit($parameter))
<div class="form-row">
    <label for="v-{{ $parameter }}">{{ \App\Oil\Parameters::label($parameter) }}@if($unit) <span class="muted">({{ $unit }})</span>@endif</label>
    <input id="v-{{ $parameter }}" type="number" step="any" min="0" name="values[{{ $parameter }}]" value="{{ $old[$parameter] ?? '' }}" inputmode="decimal">
    @if(array_key_exists($parameter, $previousValues) && $previousValues[$parameter] !== null)<span class="prev">Last: {{ $n($previousValues[$parameter]) }}</span>@endif
</div>
