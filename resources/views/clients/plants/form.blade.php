@extends('layouts.app')
@section('title', ($plant->exists ? 'Edit plant' : 'Add plant').' | ISO Admin')
@section('page_title', $plant->exists ? 'Edit plant' : 'Add plant')
@section('content')
<div class="page-head"><div>
    <h2>{{ $plant->exists ? 'Edit '.$plant->name : 'Add a plant' }}</h2>
    <p>{{ $customer->company_name }} · {{ $site->name }}</p>
</div></div>
<form method="post" action="{{ $plant->exists ? route('clients.plants.update', [$customer, $plant]) : route('clients.plants.store', [$customer, $site]) }}">
    @csrf @if($plant->exists) @method('PUT') @endif
    <div class="card" style="max-width:880px">
        <div class="form-row">
            <label for="name">Plant name</label>
            <input id="name" type="text" name="name" value="{{ old('name', $plant->name) }}" required maxlength="255" placeholder="e.g. Plant 2 – CIL">
        </div>
        <div class="form-row">
            <label for="description">What the plant does (optional)</label>
            <textarea id="description" name="description" rows="3">{{ old('description', $plant->description) }}</textarea>
        </div>
        <div class="actions">
            <button class="btn primary" type="submit">{{ $plant->exists ? 'Save plant' : 'Add plant' }}</button>
            <a class="btn" href="{{ route('clients.show', $customer) }}#site-{{ $site->id }}">Cancel</a>
        </div>
    </div>
</form>
@endsection
