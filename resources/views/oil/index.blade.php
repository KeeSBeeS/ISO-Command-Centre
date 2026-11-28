@extends('layouts.app')
@section('title','Oil analysis | ISO Admin')
@section('page_title','Oil analysis')
@section('content')
<div class="page-head">
    <div><h2>Oil analysis</h2><p>Readings across your clients. Add a reading from a plant or asset page.</p></div>
</div>
<div class="actions" style="margin-bottom:16px" role="tablist" aria-label="Show readings">
    @foreach(['review' => 'Waiting for review', 'drafts' => 'Drafts', 'problems' => 'Caution & critical', 'all' => 'All readings'] as $key => $label)
        <a class="btn {{ $filter === $key ? 'primary' : '' }}" href="{{ route('oil.index', ['show' => $key]) }}" role="tab" aria-selected="{{ $filter === $key ? 'true' : 'false' }}">{{ $label }}@isset($counts[$key]) <span class="pill {{ $filter === $key ? '' : 'off' }}" style="margin-left:4px">{{ $counts[$key] }}</span>@endisset</a>
    @endforeach
</div>
<div class="card flush">
    <div class="table-wrap" style="border:0;border-radius:0">
        <table>
            <thead><tr><th>Sample date</th><th>Client</th><th>Asset · sample point</th><th>Severity</th><th>Status</th><th>Entered by</th><th></th></tr></thead>
            <tbody>
            @forelse($samples as $sample)
                @php($point = $sample->point)
                @php($customer = $point->asset->plant->site->customer)
                <tr>
                    <td style="white-space:nowrap">{{ $sample->sample_date->format('d M Y') }}</td>
                    <td>{{ $customer->company_name }}<br><span class="muted small">{{ $point->asset->plant->site->name }} · {{ $point->asset->plant->name }}</span></td>
                    <td><strong>{{ $point->asset->name }}</strong><br><span class="muted small">{{ $point->name }}</span></td>
                    <td>@include('oil._severity', ['severity' => $sample->severity])</td>
                    <td>@include('oil._status', ['status' => $sample->status])@if($sample->report_no)<br><span class="muted small">{{ $sample->report_no }}</span>@endif</td>
                    <td>{{ $sample->creator?->name ?? '—' }}</td>
                    <td><div class="actions right"><a class="btn" href="{{ route('oil.samples.show', [$customer, $sample]) }}">Open</a></div></td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">Nothing here.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="pagination">{{ $samples->links() }}</div>
@endsection
