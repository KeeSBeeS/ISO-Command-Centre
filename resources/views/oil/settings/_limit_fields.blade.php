@php($v = fn ($f) => $limit->{$f} === null ? '' : \App\Oil\OilEvaluator::number((float) $limit->{$f}))
<div class="form-grid">
    <div class="form-row">
        <label for="{{ $prefix }}-direction">Rule</label>
        <select id="{{ $prefix }}-direction" name="direction" required>@foreach(\App\Models\OilLimit::DIRECTIONS as $value => $label)<option value="{{ $value }}" @selected($limit->direction === $value)>{{ $label }}</option>@endforeach</select>
    </div>
    <div class="form-row"><label for="{{ $prefix }}-unit">Unit</label><input id="{{ $prefix }}-unit" type="text" name="unit" value="{{ $limit->unit }}" maxlength="20"></div>
    <div class="form-row"><label for="{{ $prefix }}-cmax">Caution at or above</label><input id="{{ $prefix }}-cmax" type="number" step="any" name="caution_max" value="{{ $v('caution_max') }}"></div>
    <div class="form-row"><label for="{{ $prefix }}-crmax">Critical at or above</label><input id="{{ $prefix }}-crmax" type="number" step="any" name="critical_max" value="{{ $v('critical_max') }}"></div>
    <div class="form-row"><label for="{{ $prefix }}-cmin">Caution at or below</label><input id="{{ $prefix }}-cmin" type="number" step="any" name="caution_min" value="{{ $v('caution_min') }}"></div>
    <div class="form-row"><label for="{{ $prefix }}-crmin">Critical at or below</label><input id="{{ $prefix }}-crmin" type="number" step="any" name="critical_min" value="{{ $v('critical_min') }}"></div>
    <div class="form-row"><label for="{{ $prefix }}-bc">Band: caution ± % of new oil</label><input id="{{ $prefix }}-bc" type="number" step="any" min="0" max="100" name="band_caution_pct" value="{{ $v('band_caution_pct') }}"></div>
    <div class="form-row"><label for="{{ $prefix }}-bcr">Band: critical ± % of new oil</label><input id="{{ $prefix }}-bcr" type="number" step="any" min="0" max="100" name="band_critical_pct" value="{{ $v('band_critical_pct') }}"></div>
    <div class="form-row"><label for="{{ $prefix }}-source">Source</label><input id="{{ $prefix }}-source" type="text" name="source" value="{{ $limit->source }}" maxlength="255" placeholder="e.g. OEM manual, ASTM D445"></div>
    <div class="form-row"><label for="{{ $prefix }}-notes">Notes</label><input id="{{ $prefix }}-notes" type="text" name="notes" value="{{ $limit->notes }}" maxlength="255"></div>
</div>
<p class="muted small" style="margin-top:-6px">Only the levels for the chosen rule are kept: "too high" uses the "at or above" levels, "too low" the "at or below" levels.</p>
