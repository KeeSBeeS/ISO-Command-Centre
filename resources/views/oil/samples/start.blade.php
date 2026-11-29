@extends('layouts.app')
@section('title','Add oil analysis | ISO Admin')
@section('page_title','Add oil analysis')
@section('content')
@include('clients._crumbs', ['asset' => null])
<div class="page-head"><div><h2>Add oil analysis</h2><p>Choose the asset, then the oil compartment (sample point) the sample was taken from.</p></div></div>

<div class="grid cols-2" style="align-items:start">
    <div class="card flush">
        <div class="card-head"><h3>1. Asset</h3></div>
        @forelse($assets as $asset)
            <a class="pick-row {{ $chosen && $chosen->id === $asset->id ? 'on' : '' }}" href="{{ route('oil.start', [$customer, $plant, 'asset' => $asset->id]) }}" @if($chosen && $chosen->id === $asset->id) aria-current="true" @endif>
                <span><strong>{{ $asset->name }}</strong><br><span class="muted small">{{ $asset->area ?: 'No area' }} · {{ $asset->samplePoints->count() }} sample {{ \Illuminate\Support\Str::plural('point', $asset->samplePoints->count()) }}</span></span>
                <x-icon name="arrow-right" size="18" />
            </a>
        @empty
            <p class="muted" style="padding:16px 20px;margin:0">This plant has no assets yet. <a href="{{ route('clients.assets.create', [$customer, $plant]) }}">Add an asset</a> first.</p>
        @endforelse
    </div>
    <div class="card flush">
        <div class="card-head"><h3>2. Sample point</h3></div>
        @if(! $chosen)
            <p class="muted" style="padding:16px 20px;margin:0">Choose an asset first.</p>
        @else
            @foreach($chosen->samplePoints->where('is_active', true) as $point)
                <a class="pick-row" href="{{ route('oil.samples.create', [$customer, $point]) }}">
                    <span><strong>{{ $point->name }}</strong><br><span class="muted small">{{ \App\Models\OilApplication::labelFor($point->application) }} · {{ $point->oilLabel() }}</span></span>
                    <x-icon name="arrow-right" size="18" />
                </a>
            @endforeach
            <div style="padding:16px 20px">
                <a class="btn" href="{{ route('oil.points.create', [$customer, $chosen, 'next' => 'reading']) }}"><x-icon name="plus" size="18" /> New sample point on {{ $chosen->name }}</a>
            </div>
        @endif
    </div>
</div>
@push('head')
<style>
    .pick-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 20px; border-top: 1px solid var(--line); color: var(--text); text-decoration: none; min-height: 56px; }
    .pick-row:hover, .pick-row.on { background: var(--bg-soft); text-decoration: none; }
    .pick-row.on { box-shadow: inset 3px 0 0 var(--brand); }
</style>
@endpush
@endsection
