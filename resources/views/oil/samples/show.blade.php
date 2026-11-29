@extends('layouts.app')
@section('title','Oil reading '.$sample->sample_date->format('d M Y').' | '.$asset->name)
@section('page_title','Oil reading')
@section('content')
@php
    use App\Oil\Parameters;
    $user = auth()->user();
    $n = fn ($v) => \App\Oil\OilEvaluator::number($v === null ? null : (float) $v);
    $groups = $sample->values->groupBy('category');
    $banner = ['normal' => 'success', 'monitor' => 'info', 'caution' => 'warning', 'critical' => 'error'][$sample->severity] ?? 'info';
@endphp
@include('clients._crumbs')
<div class="page-head">
    <div>
        <h2>{{ $point->name }} · {{ $sample->sample_date->format('d M Y') }}</h2>
        <p>{{ $asset->name }} · {{ \App\Models\OilApplication::labelFor($sample->application ?? $point->application) }} · @include('oil._status', ['status' => $sample->status])@if($sample->report_no) <span class="muted">Report {{ $sample->report_no }}</span>@endif</p>
    </div>
    <div class="actions">
        <a class="btn" href="{{ route('oil.points.show', [$customer, $point]) }}"><x-icon name="trend" size="18" /> Trends</a>
        @if($canEdit)<a class="btn" href="{{ route('oil.samples.edit', [$customer, $sample]) }}"><x-icon name="edit" size="18" /> Edit values</a>@endif
        @if($sample->status === 'approved')
            <a class="btn primary" href="{{ route('oil.samples.report', [$customer, $sample]) }}"><x-icon name="download" size="18" /> Report PDF</a>
        @endif
    </div>
</div>

<div class="alert {{ $banner }}" role="status">
    <strong>{{ \App\Models\OilSample::SEVERITIES[$sample->severity] ?? 'Not rated' }}.</strong> {{ $sample->severity_reason }}
</div>

<div class="grid cols-4" style="margin-bottom:16px">
    <div class="card metric-box"><span>Laboratory</span><strong>{{ $sample->lab_name ?: '—' }}</strong>@if($sample->lab_sample_no)<small class="muted">{{ $sample->lab_sample_no }}</small>@endif</div>
    <div class="card metric-box"><span>Machine / oil hours</span><strong>{{ $n($sample->machine_hours) }} / {{ $n($sample->oil_hours) }}</strong></div>
    <div class="card metric-box"><span>ISO 4406</span><strong>{{ $sample->iso_code ?: '—' }}</strong></div>
    <div class="card metric-box"><span>Oil changed</span><strong>{{ $sample->oil_changed ? 'Yes' : 'No' }}</strong></div>
</div>

@foreach(Parameters::CATEGORY_LABELS as $category => $label)
    @continue(! isset($groups[$category]))
    <div class="card flush" style="margin-bottom:16px">
        <div class="card-head"><h3>{{ $label }}</h3></div>
        <div class="table-wrap" style="border:0;border-radius:0">
            <table class="oil-values">
                <colgroup><col style="width:36%"><col style="width:13%"><col style="width:17%"><col style="width:22%"><col style="width:12%"></colgroup>
                <thead><tr><th>Parameter</th><th>Result</th><th>Previous</th><th>Limits</th><th>Status</th></tr></thead>
                <tbody>
                @foreach($groups[$category] as $value)
                    @php($change = $changes[$value->parameter] ?? null)
                    <tr>
                        <td><strong>{{ $value->label() }}</strong>@if($source = Parameters::source($value->parameter, (string) $sample->application))<br><span class="muted small">Possible source: {{ $source }}</span>@endif</td>
                        <td style="white-space:nowrap"><strong>{{ $n($value->value) }}</strong> <span class="muted">{{ $value->unit }}</span></td>
                        <td style="white-space:nowrap">
                            @if($change)
                                {{ $n($change['previous']) }}
                                @if($change['trend'] === 'worse')<span class="pill danger" title="Worse than before">▲ {{ $change['pct'] !== null ? round($change['pct']).'%' : '' }}</span>
                                @elseif($change['trend'] === 'better')<span class="pill" title="Better than before">{{ $change['change'] > 0 ? '▲' : '▼' }} {{ $change['pct'] !== null ? round($change['pct']).'%' : '' }}</span>
                                @elseif($change['trend'] === 'changed')<span class="pill off" title="Changed since before">{{ $change['change'] > 0 ? '▲' : '▼' }} {{ $change['pct'] !== null ? round($change['pct']).'%' : '' }}</span>@endif
                            @else<span class="muted">—</span>@endif
                        </td>
                        <td class="small">@if($value->caution_at !== null || $value->critical_at !== null){{ $n($value->caution_at) }} / {{ $n($value->critical_at) }}<br>@endif<span class="muted">{{ $value->limit_source }}</span></td>
                        <td>@include('oil._value_status', ['status' => $value->status])</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endforeach
@if($sample->values->isEmpty())
    <div class="card" style="margin-bottom:16px"><p class="muted" style="margin:0">No values entered yet.</p></div>
@endif

@if(! empty($sample->data_gaps))
    <div class="card" style="margin-bottom:16px">
        <h3>Limitations</h3>
        <ul style="margin:0;padding-left:20px">@foreach($sample->data_gaps as $gap)<li>{{ $gap }}</li>@endforeach</ul>
    </div>
@endif

<div class="grid cols-2" style="align-items:start">
    @if($sample->status === 'approved')
        <div class="card">
            <h3>Report {{ $sample->report_no }}</h3>
            <p class="muted small">Approved by {{ $sample->approver?->name ?? '—' }} on {{ optional($sample->approved_at)->format('d M Y H:i') }}.</p>
            @if($sample->interpretation)<h4 style="margin:10px 0 4px">Interpretation</h4><p style="white-space:pre-line;margin:0">{{ $sample->interpretation }}</p>@endif
            @if($sample->recommendations)<h4 style="margin:10px 0 4px">Recommendations</h4><p style="white-space:pre-line;margin:0">{{ $sample->recommendations }}</p>@endif
            <div class="actions" style="margin-top:14px">
                <a class="btn primary" href="{{ route('oil.samples.report', [$customer, $sample]) }}"><x-icon name="download" size="18" /> Download PDF</a>
                <a class="btn" href="{{ route('oil.samples.report', [$customer, $sample, 'view' => 'html']) }}" target="_blank" rel="noopener">View in browser</a>
                @if($user->hasPermission('oil.review'))
                    <form method="post" action="{{ route('oil.samples.regenerate', [$customer, $sample]) }}">@csrf<button class="btn" type="submit">Make PDF again</button></form>
                    <form method="post" action="{{ route('oil.samples.reopen', [$customer, $sample]) }}" onsubmit="return confirm('Reopen this report for corrections? It keeps its number.')">@csrf<button class="btn" type="submit">Reopen</button></form>
                @endif
            </div>
        </div>
    @elseif($user->hasPermission('oil.review'))
        <div class="card">
            <h3>Review and approve</h3>
            <form method="post" action="{{ route('oil.samples.approve', [$customer, $sample]) }}">
                @csrf
                <div class="form-row">
                    <label for="interpretation">Interpretation (on the report)</label>
                    <textarea id="interpretation" name="interpretation" rows="5" required placeholder="What the results show about the oil and the machine.">{{ old('interpretation', $sample->interpretation) }}</textarea>
                </div>
                <div class="form-row">
                    <label for="recommendations">Recommendations</label>
                    <textarea id="recommendations" name="recommendations" rows="4" placeholder="e.g. Resample in 250 hours. Check the breather.">{{ old('recommendations', $sample->recommendations) }}</textarea>
                </div>
                <div class="actions">
                    <button class="btn primary" type="submit"><x-icon name="check" size="18" /> Approve and make report</button>
                    <a class="btn" href="{{ route('oil.samples.report', [$customer, $sample, 'view' => 'html']) }}" target="_blank" rel="noopener">Preview report</a>
                </div>
            </form>
        </div>
    @else
        <div class="card">
            <h3>{{ $sample->status === 'draft' ? 'Draft' : 'Waiting for review' }}</h3>
            <p class="muted">{{ $sample->status === 'draft' ? 'Send it for review when the values are complete.' : 'A reviewer will check the values and approve the report.' }}</p>
            @if($sample->status === 'draft' && $user->hasPermission('oil.create'))
                <form method="post" action="{{ route('oil.samples.submit', [$customer, $sample]) }}">@csrf<button class="btn primary" type="submit">Send for review</button></form>
            @endif
        </div>
    @endif

    <div class="card">
        <h3>About this reading</h3>
        <p class="muted small" style="margin-top:0">Entered by {{ $sample->creator?->name ?? '—' }} on {{ $sample->created_at->format('d M Y') }}{{ $sample->source === 'upload' ? ' from an uploaded lab report' : '' }}.@if($previous) Compared with the reading of <a href="{{ route('oil.samples.show', [$customer, $previous]) }}">{{ $previous->sample_date->format('d M Y') }}</a>; changes under 5% are ignored.@endif</p>
        @if($sample->status === 'draft' && $user->hasPermission('oil.review'))
            <form method="post" action="{{ route('oil.samples.submit', [$customer, $sample]) }}" style="margin-bottom:8px">@csrf<button class="btn" type="submit">Mark as waiting for review</button></form>
        @endif
        @if($user->hasPermission('oil.delete'))
            <form method="post" action="{{ route('oil.samples.destroy', [$customer, $sample]) }}" onsubmit="return confirm('Delete this reading?')">@csrf @method('DELETE')
                <button class="btn danger" type="submit"><x-icon name="trash" size="18" /> Delete reading</button>
            </form>
        @endif
    </div>
</div>
@push('head')
<style>
    .oil-values { table-layout: fixed; min-width: 720px; }
    .oil-values td { word-break: break-word; }
</style>
@endpush
@endsection
