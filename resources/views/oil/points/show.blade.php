@extends('layouts.app')
@section('title', $point->name.' | '.$asset->name)
@section('page_title','Sample point')
@section('content')
@php
    $user = auth()->user();
    $latest = $readings->first();
    $n = fn ($v) => \App\Oil\OilEvaluator::number($v === null ? null : (float) $v);
@endphp
@include('clients._crumbs')
<div class="page-head">
    <div>
        <h2>{{ $point->name }}</h2>
        <p>{{ \App\Models\OilApplication::labelFor($point->application) }} · {{ $point->oilLabel() }}@if($point->capacity_l) · {{ $n($point->capacity_l) }} L @endif @unless($point->is_active)<span class="pill off">Not in use</span>@endunless</p>
    </div>
    <div class="actions">
        @if($user->hasPermission('oil.review'))<a class="btn" href="{{ route('oil.points.edit', [$customer, $point]) }}"><x-icon name="edit" size="18" /> Edit</a>@endif
        @if($user->hasPermission('oil.create'))<a class="btn primary" href="{{ route('oil.samples.create', [$customer, $point]) }}"><x-icon name="plus" size="18" /> Add reading</a>@endif
    </div>
</div>

@if($latest)
    <div class="alert {{ ['normal' => 'success', 'monitor' => 'info', 'caution' => 'warning', 'critical' => 'error'][$latest->severity] ?? 'info' }}">
        <strong>Latest reading {{ $latest->sample_date->format('d M Y') }}: {{ \App\Models\OilSample::SEVERITIES[$latest->severity] ?? 'Not rated' }}.</strong> {{ $latest->severity_reason }}
    </div>
@endif

<div class="card flush" style="margin-bottom:16px">
    <div class="card-head"><h3>Readings</h3><span class="muted small">{{ $readings->count() }} kept, newest first</span></div>
    <div class="table-wrap" style="border:0;border-radius:0">
        <table>
            <thead><tr><th>Sample date</th><th>Hours (machine / oil)</th><th>ISO 4406</th><th>Severity</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($readings as $reading)
                <tr>
                    <td style="white-space:nowrap"><strong>{{ $reading->sample_date->format('d M Y') }}</strong>@if($reading->oil_changed)<br><span class="muted small">Oil changed</span>@endif</td>
                    <td>{{ $n($reading->machine_hours) }} / {{ $n($reading->oil_hours) }}</td>
                    <td>{{ $reading->iso_code ?: '—' }}</td>
                    <td>@include('oil._severity', ['severity' => $reading->severity])</td>
                    <td>@include('oil._status', ['status' => $reading->status])</td>
                    <td><div class="actions right"><a class="btn" href="{{ route('oil.samples.show', [$customer, $reading]) }}">Open</a></div></td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No readings yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

@php($charted = array_filter($series, fn ($s) => count($s['points']) > 1))
@php($single = array_diff_key($series, $charted))
@if($series)
    <h3 style="margin:24px 0 12px">Trends</h3>
    @if($single)
        <p class="muted small">Measured once so far: {{ collect($single)->map(fn ($s) => $s['label'].' '.$n(end($s['points'])['value']).' '.$s['unit'])->implode(' · ') }}.</p>
    @endif
    @if(! $charted)<p class="muted">Trends appear from the second reading.</p>@endif
    <div class="grid cols-2">
        @foreach($charted as $parameter => $s)
            <div class="card">
                <div class="card-head" style="margin-bottom:6px"><h3 style="font-size:15px">{{ $s['label'] }}</h3><span class="muted small">{{ $s['unit'] }}</span></div>
                @include('oil.points._chart', ['s' => $s])
                <details style="margin-top:6px">
                    <summary class="small muted">Values</summary>
                    <table class="small" style="margin-top:6px">
                        @foreach(array_reverse($s['points']) as $p)
                            <tr><td>{{ date('d M Y', strtotime($p['date'])) }}</td><td style="text-align:right">{{ $n($p['value']) }}</td><td>@include('oil._value_status', ['status' => $p['status']])</td></tr>
                        @endforeach
                    </table>
                </details>
            </div>
        @endforeach
    </div>
@endif

@if($user->hasPermission('oil.delete'))
    <div class="card" style="margin-top:16px">
        <h3>Delete sample point</h3>
        <p class="muted small">Hides the sample point and its readings. It can be restored from the client page.</p>
        <form method="post" action="{{ route('oil.points.destroy', [$customer, $point]) }}" onsubmit="return confirm('Delete {{ addslashes($point->name) }}?')">@csrf @method('DELETE')
            <button class="btn danger" type="submit"><x-icon name="trash" size="18" /> Delete sample point</button>
        </form>
    </div>
@endif
@endsection
