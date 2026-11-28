@extends('layouts.app')
@section('title', ($sample->exists ? 'Edit reading' : 'New reading').' | ISO Admin')
@section('page_title', $sample->exists ? 'Edit oil reading' : 'New oil reading')
@section('content')
@php
    use App\Oil\Parameters;
    $old = old('values', $values);
    $n = fn ($v) => \App\Oil\OilEvaluator::number($v === null ? null : (float) $v);
@endphp
@include('clients._crumbs')
<div class="page-head"><div>
    <h2>{{ $point->name }} on {{ $asset->name }}</h2>
    <p>{{ \App\Models\OilApplication::labelFor($point->application) }} · {{ $point->oilLabel() }}. Leave a value empty if the lab didn't test it: empty is never read as 0.</p>
</div></div>

<form method="post" action="{{ $sample->exists ? route('oil.samples.update', [$customer, $sample]) : route('oil.samples.store', [$customer, $point]) }}">
    @csrf @if($sample->exists) @method('PUT') @endif
    <div class="card" style="margin-bottom:16px">
        <h3>Sample</h3>
        <div class="grid cols-4">
            <div class="form-row"><label for="sample_date">Sample date</label><input id="sample_date" type="date" name="sample_date" value="{{ old('sample_date', optional($sample->sample_date)->format('Y-m-d')) }}" max="{{ today()->format('Y-m-d') }}" required></div>
            <div class="form-row"><label for="lab_name">Laboratory</label><input id="lab_name" type="text" name="lab_name" value="{{ old('lab_name', $sample->lab_name ?? $previous?->lab_name) }}" maxlength="120"></div>
            <div class="form-row"><label for="lab_sample_no">Lab sample number</label><input id="lab_sample_no" type="text" name="lab_sample_no" value="{{ old('lab_sample_no', $sample->lab_sample_no) }}" maxlength="120"></div>
            <div class="form-row"><label for="iso_code">ISO 4406 code</label><input id="iso_code" type="text" name="iso_code" value="{{ old('iso_code', $sample->iso_code) }}" maxlength="20" placeholder="19/17/14" inputmode="numeric"></div>
            <div class="form-row"><label for="machine_hours">Machine hours</label><input id="machine_hours" type="number" step="any" min="0" name="machine_hours" value="{{ old('machine_hours', $sample->machine_hours) }}"></div>
            <div class="form-row"><label for="oil_hours">Oil hours</label><input id="oil_hours" type="number" step="any" min="0" name="oil_hours" value="{{ old('oil_hours', $sample->oil_hours) }}"></div>
            <div class="form-row"><label class="check" style="margin-top:26px"><input type="checkbox" name="oil_changed" value="1" @checked(old('oil_changed', $sample->oil_changed))><span>Oil changed at sampling</span></label></div>
        </div>
    </div>

    @foreach($groups as $category => $parameters)
        @php($common = array_values(array_intersect($parameters, Parameters::COMMON)))
        @php($more = array_values(array_diff($parameters, Parameters::COMMON)))
        @php($moreFilled = collect($more)->contains(fn ($p) => ($old[$p] ?? null) !== null && ($old[$p] ?? '') !== ''))
        <div class="card" style="margin-bottom:16px">
            <h3>{{ Parameters::CATEGORY_LABELS[$category] }}</h3>
            <div class="values-grid">
                @foreach($common as $parameter)
                    @include('oil.samples._value_input')
                @endforeach
            </div>
            @if($more)
                <details @if($moreFilled || $common === []) open @endif style="margin-top:8px">
                    <summary class="small"><strong>More {{ strtolower(Parameters::CATEGORY_LABELS[$category]) }}</strong></summary>
                    <div class="values-grid" style="margin-top:10px">
                        @foreach($more as $parameter)
                            @include('oil.samples._value_input')
                        @endforeach
                    </div>
                </details>
            @endif
        </div>
    @endforeach

    <div class="card">
        <div class="actions">
            @if(! $sample->exists || $sample->status === 'draft')
                <button class="btn primary" type="submit" name="then" value="review">Save and send for review</button>
                <button class="btn" type="submit" name="then" value="draft">Save as draft</button>
            @else
                <button class="btn primary" type="submit">Save reading</button>
            @endif
            <a class="btn" href="{{ $sample->exists ? route('oil.samples.show', [$customer, $sample]) : route('oil.points.show', [$customer, $point]) }}">Cancel</a>
        </div>
        <p class="muted small" style="margin-bottom:0">Values are checked against the limits for {{ strtolower(\App\Models\OilApplication::labelFor($point->application)) }} as soon as you save.</p>
    </div>
</form>
@push('head')
<style>
    .values-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 12px 16px; }
    .values-grid .form-row { margin-bottom: 0; }
    .values-grid label { font-size: 13px; }
    .values-grid .prev { display: block; font-size: 12px; color: var(--muted); margin-top: 2px; }
    @media (max-width: 560px) { .values-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; } }
</style>
@endpush
@endsection
