@extends('layouts.app')
@section('title','Record service | ISO Admin')
@section('page_title','Record service')
@section('content')
@include('clients._crumbs')
<div class="page-head"><div><h2>Record a service</h2><p>{{ $equipment->label() }} on {{ $asset->name }}</p></div></div>
<form method="post" action="{{ route('clients.services.store', [$customer, $equipment]) }}" enctype="multipart/form-data">
    @csrf
    <div class="card" style="max-width:880px">
        <div class="form-grid">
            <div class="form-row"><label for="serviced_on">Date</label><input id="serviced_on" type="date" name="serviced_on" value="{{ old('serviced_on', $service->serviced_on->format('Y-m-d')) }}" max="{{ today()->format('Y-m-d') }}" required></div>
            <div class="form-row">
                <label for="action">What was done</label>
                <select id="action" name="action" required>@foreach(\App\Models\EquipmentService::ACTIONS as $value => $label)<option value="{{ $value }}" @selected(old('action', $service->action) === $value)>{{ $label }}</option>@endforeach</select>
            </div>
            <div class="form-row"><label for="performed_by">Done by</label><input id="performed_by" type="text" name="performed_by" value="{{ old('performed_by', $service->performed_by) }}" maxlength="120"></div>
        </div>
        <div class="form-row"><label for="notes">Notes</label><textarea id="notes" name="notes" rows="3" placeholder="Condition found, parts used, readings…">{{ old('notes') }}</textarea></div>
        <div class="form-row">
            <label for="service-photos">Photos (optional)</label>
            <input id="service-photos" type="file" name="photos[]" accept="image/*" multiple data-shrink-photos>
            <small class="muted" data-photo-status aria-live="polite"></small>
        </div>
        <p class="muted small">Choosing "Removed" marks the equipment as removed and stops its reminders.</p>
        <div class="actions">
            <button class="btn primary" type="submit">Save service</button>
            <a class="btn" href="{{ route('clients.equipment.show', [$customer, $equipment]) }}">Cancel</a>
        </div>
    </div>
</form>
@include('clients._photo_script')
@endsection
