@extends('layouts.app')
@section('title', ($asset->exists ? 'Edit asset' : 'Add asset').' | ISO Admin')
@section('page_title', $asset->exists ? 'Edit asset' : 'Add asset')
@section('content')
@include('clients._crumbs')
<div class="page-head"><div>
    <h2>{{ $asset->exists ? 'Edit '.$asset->name : 'Add an asset' }}</h2>
    <p>An asset is one of the client's machines on {{ $plant->name }}, such as Mill A.</p>
</div></div>
<form method="post" action="{{ $asset->exists ? route('clients.assets.update', [$customer, $asset]) : route('clients.assets.store', [$customer, $plant]) }}">
    @csrf @if($asset->exists) @method('PUT') @endif
    <div class="card" style="max-width:880px">
        <div class="form-grid">
            <div class="form-row">
                <label for="name">Name or tag</label>
                <input id="name" type="text" name="name" value="{{ old('name', $asset->name) }}" required maxlength="255" placeholder="e.g. Mill A, CV-104 drive">
            </div>
            <div class="form-row">
                <label for="asset_type_id">Type</label>
                <select id="asset_type_id" name="asset_type_id">
                    <option value="">Choose…</option>
                    @foreach($types as $type)
                        <option value="{{ $type->id }}" @selected((int) old('asset_type_id', $asset->asset_type_id) === $type->id)>{{ $type->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-row">
                <label for="area">Area / section (optional)</label>
                <input id="area" type="text" name="area" value="{{ old('area', $asset->area) }}" maxlength="120" list="plant-areas" placeholder="e.g. Milling, Crushing" autocomplete="off">
                <datalist id="plant-areas">@foreach($areas as $area)<option value="{{ $area }}">@endforeach</datalist>
                <small class="muted">Assets are grouped by area on the plant page.</small>
            </div>
            <div class="form-row">
                <label for="status">Status</label>
                <select id="status" name="status" required>
                    @foreach(\App\Models\ClientAsset::STATUSES as $value => $label)
                        <option value="{{ $value }}" @selected(old('status', $asset->status) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-row"><label for="manufacturer">Manufacturer</label><input id="manufacturer" type="text" name="manufacturer" value="{{ old('manufacturer', $asset->manufacturer) }}" maxlength="120"></div>
            <div class="form-row"><label for="model">Model</label><input id="model" type="text" name="model" value="{{ old('model', $asset->model) }}" maxlength="120"></div>
            <div class="form-row"><label for="serial_number">Serial number</label><input id="serial_number" type="text" name="serial_number" value="{{ old('serial_number', $asset->serial_number) }}" maxlength="120"></div>
            <div class="form-row">
                <label for="criticality">Criticality (optional)</label>
                <select id="criticality" name="criticality">
                    <option value="">Not set</option>
                    @foreach(\App\Models\ClientAsset::CRITICALITY as $value => $label)
                        <option value="{{ $value }}" @selected(old('criticality', $asset->criticality) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="form-row"><label for="notes">Notes (optional)</label><textarea id="notes" name="notes" rows="3">{{ old('notes', $asset->notes) }}</textarea></div>
        <div class="actions">
            <button class="btn primary" type="submit">{{ $asset->exists ? 'Save asset' : 'Add asset' }}</button>
            <a class="btn" href="{{ $asset->exists ? route('clients.assets.show', [$customer, $asset]) : route('clients.plants.show', [$customer, $plant]) }}">Cancel</a>
        </div>
        @if(! $asset->exists)<p class="muted small" style="margin-bottom:0">Photos and equipment are added on the asset page next.</p>@endif
    </div>
</form>
@endsection
