@extends('layouts.app')
@section('title', ($site->exists ? 'Edit site' : 'Add site').' | ISO Admin')
@section('page_title', $site->exists ? 'Edit site' : 'Add site')
@section('content')
<div class="page-head"><div>
    <h2>{{ $site->exists ? 'Edit '.$site->name : 'Add a site' }}</h2>
    <p>{{ $customer->company_name }}. A site is a physical location, such as a mine or a factory.</p>
</div></div>
<form method="post" action="{{ $site->exists ? route('clients.sites.update', [$customer, $site]) : route('clients.sites.store', $customer) }}">
    @csrf @if($site->exists) @method('PUT') @endif
    <div class="card" style="max-width:880px">
        <div class="form-row">
            <label for="name">Site name</label>
            <input id="name" type="text" name="name" value="{{ old('name', $site->name) }}" required maxlength="255" placeholder="e.g. Ergo Plant – Brakpan">
        </div>
        <div class="form-grid">
            <div class="form-row">
                <label for="town">Town or nearest town</label>
                <input id="town" type="text" name="town" value="{{ old('town', $site->town) }}" required maxlength="120" placeholder="e.g. Brakpan">
            </div>
            <div class="form-row">
                <label for="province">Province</label>
                <select id="province" name="province" required>
                    <option value="">Choose…</option>
                    @foreach(\App\Models\ClientSite::PROVINCES as $province)
                        <option value="{{ $province }}" @selected(old('province', $site->province) === $province)>{{ $province }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="form-row">
            <label for="address">Street address or directions (optional)</label>
            <textarea id="address" name="address" rows="2">{{ old('address', $site->address) }}</textarea>
        </div>
        <div class="form-grid">
            <div class="form-row">
                <label for="latitude">GPS latitude (optional)</label>
                <input id="latitude" type="text" inputmode="decimal" name="latitude" value="{{ old('latitude', $site->latitude) }}" placeholder="-26.2365">
            </div>
            <div class="form-row">
                <label for="longitude">GPS longitude (optional)</label>
                <input id="longitude" type="text" inputmode="decimal" name="longitude" value="{{ old('longitude', $site->longitude) }}" placeholder="28.3694">
            </div>
        </div>
        <p class="muted small" style="margin-top:-8px">With a GPS pin, "Open map" goes straight to the gate. Tip: in Google Maps, press and hold the spot and copy the two numbers.</p>
        <div class="form-row">
            <label for="notes">Notes (optional)</label>
            <textarea id="notes" name="notes" rows="3" placeholder="Access requirements, gate, induction…">{{ old('notes', $site->notes) }}</textarea>
        </div>
        <div class="actions">
            <button class="btn primary" type="submit">{{ $site->exists ? 'Save site' : 'Add site' }}</button>
            <a class="btn" href="{{ route('clients.show', $customer) }}">Cancel</a>
        </div>
    </div>
</form>
@endsection
