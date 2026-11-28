@extends('layouts.app')
@section('title', $type->name.' | Asset settings')
@section('page_title','Equipment type')
@section('content')
<p class="small"><a href="{{ route('asset_settings.index') }}">‹ Asset settings</a></p>
<div class="page-head"><div><h2>{{ $type->name }}</h2><p>The extra details asked for when this equipment is added. Removing a field that has values only hides it; the values are kept.</p></div></div>

<div class="grid cols-2" style="align-items:start;margin-bottom:16px">
    <div class="card">
        <h3>Type</h3>
        <form method="post" action="{{ route('asset_settings.equipment_types.update', $type) }}">@csrf @method('PUT')
            <div class="form-grid">
                <div class="form-row"><label for="type-name">Name</label><input id="type-name" type="text" name="name" value="{{ $type->name }}" required maxlength="120"></div>
                <div class="form-row"><label for="type-order">Order in the list</label><input id="type-order" type="number" name="sort_order" value="{{ $type->sort_order }}" min="0" max="10000"></div>
            </div>
            <div class="form-row"><label class="check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($type->is_active)><span>In use (hidden types stay on existing equipment)</span></label></div>
            <div class="actions"><button class="btn primary" type="submit">Save type</button></div>
        </form>
        <form method="post" action="{{ route('asset_settings.equipment_types.destroy', $type) }}" onsubmit="return confirm('Remove {{ addslashes($type->name) }}?')" style="margin-top:12px">@csrf @method('DELETE')
            <button class="btn danger" type="submit"><x-icon name="trash" size="18" /> Remove type</button>
        </form>
    </div>
    <div class="card">
        <h3>Add a field</h3>
        @include('settings.assets._field_form', ['field' => new \App\Models\EquipmentField(['field_type' => 'text', 'sort_order' => ($type->fields->max('sort_order') ?? 0) + 10]), 'action' => route('asset_settings.fields.store', $type), 'method' => 'POST', 'button' => 'Add field'])
    </div>
</div>

<div class="card flush">
    <div class="card-head"><h3>Fields</h3></div>
    @forelse($type->fields as $field)
        <details class="field-row" @if($errors->any() && old('field_id') == $field->id) open @endif>
            <summary>
                <strong>{{ $field->label }}</strong>
                <span class="muted small">{{ \App\Models\EquipmentField::TYPES[$field->field_type] ?? $field->field_type }}@if($field->unit) · {{ $field->unit }}@endif @if($field->is_required) · required @endif</span>
                @unless($field->is_active)<span class="pill off">Hidden</span>@endunless
            </summary>
            <div style="padding-top:12px">
                @include('settings.assets._field_form', ['action' => route('asset_settings.fields.update', [$type, $field]), 'method' => 'PUT', 'button' => 'Save field'])
                <form method="post" action="{{ route('asset_settings.fields.destroy', [$type, $field]) }}" onsubmit="return confirm('Remove {{ addslashes($field->label) }}?')" style="margin-top:8px">@csrf @method('DELETE')
                    <button class="btn danger" type="submit"><x-icon name="trash" size="16" /> Remove field</button>
                </form>
            </div>
        </details>
    @empty
        <p class="muted" style="padding:16px 20px;margin:0">No extra fields yet.</p>
    @endforelse
</div>
@push('head')
<style>
    .field-row { border-top: 1px solid var(--line); padding: 14px 20px; }
    .field-row summary { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; min-height: 32px; }
</style>
@endpush
@endsection
