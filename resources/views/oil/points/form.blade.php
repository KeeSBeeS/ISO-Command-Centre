@extends('layouts.app')
@section('title', ($point->exists ? 'Edit sample point' : 'New sample point').' | ISO Admin')
@section('page_title', $point->exists ? 'Edit sample point' : 'New sample point')
@section('content')
@include('clients._crumbs')
<div class="page-head"><div>
    <h2>{{ $point->exists ? 'Edit '.$point->name : 'New sample point on '.$asset->name }}</h2>
    <p>A sample point is one oil compartment, such as the main gearbox or the hydraulic unit. Its application decides which limits apply.</p>
</div></div>
<form method="post" action="{{ $point->exists ? route('oil.points.update', [$customer, $point]) : route('oil.points.store', [$customer, $asset]) }}">
    @csrf @if($point->exists) @method('PUT') @endif
    @if($next)<input type="hidden" name="next" value="{{ $next }}">@endif
    <div class="card" style="max-width:880px">
        <div class="form-grid">
            <div class="form-row"><label for="name">Name</label><input id="name" type="text" name="name" value="{{ old('name', $point->name) }}" required maxlength="255" placeholder="e.g. Main gearbox"></div>
            <div class="form-row">
                <label for="application">Application</label>
                <select id="application" name="application" required>@foreach($applications as $code => $label)<option value="{{ $code }}" @selected(old('application', $point->application) === $code)>{{ $label }}</option>@endforeach</select>
            </div>
            <div class="form-row"><label for="oil_brand">Oil brand</label><input id="oil_brand" type="text" name="oil_brand" value="{{ old('oil_brand', $point->oil_brand) }}" maxlength="120" placeholder="e.g. Shell"></div>
            <div class="form-row"><label for="oil_product">Oil product</label><input id="oil_product" type="text" name="oil_product" value="{{ old('oil_product', $point->oil_product) }}" maxlength="120" placeholder="e.g. Omala S2 GX"></div>
            <div class="form-row">
                <label for="iso_vg">ISO VG grade</label>
                <input id="iso_vg" type="number" name="iso_vg" min="1" max="10000" value="{{ old('iso_vg', $point->iso_vg) }}" placeholder="e.g. 320">
                <small class="muted">Used as the new-oil viscosity at 40 °C when the field below is empty.</small>
            </div>
            <div class="form-row"><label for="capacity_l">Capacity (litres)</label><input id="capacity_l" type="number" step="any" min="0" name="capacity_l" value="{{ old('capacity_l', $point->capacity_l) }}"></div>
            <div class="form-row"><label for="reference_visc40">New-oil viscosity @ 40 °C (cSt)</label><input id="reference_visc40" type="number" step="any" min="0" name="reference_visc40" value="{{ old('reference_visc40', $point->reference_visc40) }}"></div>
            <div class="form-row"><label for="reference_visc100">New-oil viscosity @ 100 °C (cSt)</label><input id="reference_visc100" type="number" step="any" min="0" name="reference_visc100" value="{{ old('reference_visc100', $point->reference_visc100) }}"></div>
        </div>
        <div class="form-row"><label for="notes">Notes</label><textarea id="notes" name="notes" rows="2" placeholder="Where to take the sample, sample valve, …">{{ old('notes', $point->notes) }}</textarea></div>
        @if($point->exists)
            <div class="form-row"><label class="check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $point->is_active))><span>In use (unused points are hidden when adding readings)</span></label></div>
            <p class="muted small">Readings not yet approved are checked again against these details when you save.</p>
        @endif
        <div class="actions">
            <button class="btn primary" type="submit">{{ $point->exists ? 'Save sample point' : ($next === 'reading' ? 'Add and enter reading' : 'Add sample point') }}</button>
            <a class="btn" href="{{ $point->exists ? route('oil.points.show', [$customer, $point]) : route('clients.assets.show', [$customer, $asset]) }}">Cancel</a>
        </div>
    </div>
</form>
@endsection
