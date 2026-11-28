@extends('layouts.app')
@section('title','Add equipment | ISO Admin')
@section('page_title','Add equipment')
@section('content')
@include('clients._crumbs')
<div class="page-head"><div><h2>What are you adding to {{ $asset->name }}?</h2><p>The type decides which details are asked for.</p></div></div>
<div class="grid cols-3">
    @foreach($types as $type)
        <a class="card type-pick" href="{{ route('clients.equipment.create', [$customer, $asset, 'type' => $type->id]) }}">
            <strong>{{ $type->name }}</strong>
            <x-icon name="arrow-right" size="18" />
        </a>
    @endforeach
</div>
@push('head')
<style>
    .type-pick { display: flex; align-items: center; justify-content: space-between; gap: 12px; min-height: 64px; color: var(--text); text-decoration: none; }
    .type-pick:hover { border-color: var(--brand); text-decoration: none; }
</style>
@endpush
<p style="margin-top:16px"><a class="btn" href="{{ route('clients.assets.show', [$customer, $asset]) }}">Cancel</a></p>
@endsection
