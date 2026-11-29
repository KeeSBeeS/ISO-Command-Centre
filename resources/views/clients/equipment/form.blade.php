@extends('layouts.app')
@section('title', ($equipment->exists ? 'Edit equipment' : 'Add '.$type->name).' | ISO Admin')
@section('page_title', $equipment->exists ? 'Edit equipment' : 'Add equipment')
@section('content')
@include('clients._crumbs')
@php($details = old('details', $equipment->details ?? []))
<div class="page-head"><div>
    <h2>{{ $equipment->exists ? 'Edit '.$equipment->label() : 'Add '.strtolower($type->name).' to '.$asset->name }}</h2>
    <p>{{ $equipment->exists ? $asset->name : 'Photos and services are added on the equipment page next.' }}</p>
</div></div>
<form method="post" action="{{ $equipment->exists ? route('clients.equipment.update', [$customer, $equipment]) : route('clients.equipment.store', [$customer, $asset]) }}">
    @csrf @if($equipment->exists) @method('PUT') @else <input type="hidden" name="equipment_type_id" value="{{ $type->id }}"> @endif
    <div class="grid cols-2" style="align-items:start">
        <div class="card">
            <h3>{{ $type->name }}</h3>
            <div class="form-row">
                <label for="position">Position on the asset</label>
                <input id="position" type="text" name="position" value="{{ old('position', $equipment->position) }}" maxlength="255" placeholder="e.g. Gearbox drive end">
            </div>
            <div class="form-grid">
                <div class="form-row"><label for="manufacturer">Manufacturer / brand</label><input id="manufacturer" type="text" name="manufacturer" value="{{ old('manufacturer', $equipment->manufacturer) }}" maxlength="120"></div>
                <div class="form-row"><label for="model">Model / part number</label><input id="model" type="text" name="model" value="{{ old('model', $equipment->model) }}" maxlength="120"></div>
                <div class="form-row"><label for="quantity">Quantity</label><input id="quantity" type="number" name="quantity" min="1" max="1000" value="{{ old('quantity', $equipment->quantity) }}" required></div>
                @if($equipment->exists)
                    <div class="form-row">
                        <label for="status">Status</label>
                        <select id="status" name="status">@foreach(\App\Models\InstalledEquipment::STATUSES as $value => $label)<option value="{{ $value }}" @selected(old('status', $equipment->status) === $value)>{{ $label }}</option>@endforeach</select>
                    </div>
                @endif
            </div>
            <div class="form-row">
                <label for="serial_numbers">Serial number(s)</label>
                <textarea id="serial_numbers" name="serial_numbers" rows="2" placeholder="One per line when there are several">{{ old('serial_numbers', $equipment->serial_numbers) }}</textarea>
            </div>
            <div class="form-grid">
                <div class="form-row"><label for="installed_on">Installed on</label><input id="installed_on" type="date" name="installed_on" value="{{ old('installed_on', optional($equipment->installed_on)->format('Y-m-d')) }}" max="{{ today()->format('Y-m-d') }}"></div>
                <div class="form-row"><label for="installed_by">Installed by</label><input id="installed_by" type="text" name="installed_by" value="{{ old('installed_by', $equipment->installed_by ?? auth()->user()->name) }}" maxlength="120"></div>
            </div>
            <div class="form-row"><label class="check"><input type="hidden" name="supplied_by_us" value="0"><input type="checkbox" name="supplied_by_us" value="1" @checked(old('supplied_by_us', $equipment->supplied_by_us))><span>Supplied by us</span></label></div>
        </div>

        <div class="stack">
            <div class="card">
                <h3>Service</h3>
                <div class="form-grid">
                    <div class="form-row">
                        <label for="service_interval_days">Service every (days)</label>
                        <input id="service_interval_days" type="number" name="service_interval_days" min="1" max="3650" value="{{ old('service_interval_days', $equipment->service_interval_days) }}" placeholder="e.g. 90">
                        <small class="muted">Leave empty for no reminder.</small>
                    </div>
                    <div class="form-row">
                        <label for="last_service_on">Last service</label>
                        <input id="last_service_on" type="date" name="last_service_on" value="{{ old('last_service_on', optional($equipment->last_service_on)->format('Y-m-d')) }}" max="{{ today()->format('Y-m-d') }}">
                        <small class="muted">Set automatically when a service is recorded.</small>
                    </div>
                </div>
            </div>
            @if($type->activeFields->isNotEmpty())
                <div class="card">
                    <h3>{{ $type->name }} details</h3>
                    <div class="form-grid">
                        @foreach($type->activeFields as $field)
                            @php($value = $details[$field->key] ?? null)
                            @php($id = 'detail-'.$field->key)
                            <div class="form-row">
                                @if($field->field_type === 'boolean')
                                    <label class="check" style="margin-top:24px"><input type="hidden" name="details[{{ $field->key }}]" value="0"><input id="{{ $id }}" type="checkbox" name="details[{{ $field->key }}]" value="1" @checked((bool) $value)><span>{{ $field->label }}</span></label>
                                @else
                                    <label for="{{ $id }}">{{ $field->label }}@if($field->unit) ({{ $field->unit }})@endif @if($field->is_required)*@endif</label>
                                    @switch($field->field_type)
                                        @case('select')
                                            <select id="{{ $id }}" name="details[{{ $field->key }}]" @required($field->is_required)>
                                                <option value="">—</option>
                                                @foreach($field->options ?? [] as $option)<option value="{{ $option }}" @selected($value === $option)>{{ $option }}</option>@endforeach
                                            </select>
                                            @break
                                        @case('number')<input id="{{ $id }}" type="number" step="any" name="details[{{ $field->key }}]" value="{{ $value }}" @required($field->is_required)>@break
                                        @case('date')<input id="{{ $id }}" type="date" name="details[{{ $field->key }}]" value="{{ $value }}" @required($field->is_required)>@break
                                        @default<input id="{{ $id }}" type="text" name="details[{{ $field->key }}]" value="{{ $value }}" maxlength="255" @required($field->is_required)>
                                    @endswitch
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
            <div class="card">
                <div class="form-row"><label for="notes">Notes</label><textarea id="notes" name="notes" rows="3">{{ old('notes', $equipment->notes) }}</textarea></div>
                <div class="actions">
                    <button class="btn primary" type="submit">{{ $equipment->exists ? 'Save equipment' : 'Add equipment' }}</button>
                    <a class="btn" href="{{ $equipment->exists ? route('clients.equipment.show', [$customer, $equipment]) : route('clients.assets.show', [$customer, $asset]) }}">Cancel</a>
                </div>
            </div>
        </div>
    </div>
</form>
@endsection
