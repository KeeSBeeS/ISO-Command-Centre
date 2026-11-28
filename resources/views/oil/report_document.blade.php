@php
    use App\Oil\Parameters;
    use App\Oil\OilEvaluator;
    $n = fn ($v) => OilEvaluator::number($v === null ? null : (float) $v);
    $sevColour = ['normal' => '#067647', 'monitor' => '#175cd3', 'caution' => '#b54708', 'critical' => '#b42318'][$sample->severity] ?? '#475467';
    $sevBg = ['normal' => '#ecfdf3', 'monitor' => '#eff8ff', 'caution' => '#fffaeb', 'critical' => '#fef3f2'][$sample->severity] ?? '#f2f4f7';
    $statusLabel = ['ok' => 'OK', 'caution' => 'Caution', 'critical' => 'Critical', 'no_limit' => '—', 'not_tested' => 'Not tested'];
    $statusColour = ['caution' => '#b54708', 'critical' => '#b42318'];
    $groups = $sample->values->groupBy('category');
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Oil analysis report {{ $sample->report_no }}</title>
<style>
    body { font-family: dejavusans, Arial, sans-serif; font-size: 9.5pt; color: #101828; margin: 0; }
    @if(! $forPdf) body { max-width: 820px; margin: 24px auto; padding: 0 16px; } @endif
    h1 { font-size: 16pt; margin: 0 0 2px; }
    h2 { font-size: 11pt; margin: 16px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #d0d5dd; }
    table { width: 100%; border-collapse: collapse; }
    table.vals { table-layout: fixed; }
    .meta td { padding: 3px 6px 3px 0; vertical-align: top; }
    .meta .k { color: #667085; width: 28%; }
    .vals th { text-align: left; font-size: 8pt; color: #475467; border-bottom: 1px solid #d0d5dd; padding: 4px; }
    .vals td { padding: 4px; border-bottom: 1px solid #eaecf0; vertical-align: top; }
    .num { text-align: right; white-space: nowrap; }
    .sev { background: {{ $sevBg }}; color: {{ $sevColour }}; border: 1px solid {{ $sevColour }}; padding: 8px 10px; margin: 10px 0; }
    .sev strong { font-size: 12pt; }
    .muted { color: #667085; }
    .small { font-size: 8pt; }
    .letterhead { width: 100%; margin-bottom: 8px; }
    .text { white-space: pre-line; }
</style>
</head>
<body>
@if($letterhead)<img class="letterhead" src="{{ $letterhead }}" alt="{{ $company }}">@else<div style="font-size:13pt;font-weight:bold;margin-bottom:8px">{{ $company }}</div>@endif

<h1>Oil analysis report</h1>
<div class="muted">Report {{ $sample->report_no ?? '(draft)' }}@if($sample->approved_at) · approved {{ $sample->approved_at->format('d M Y') }}@endif</div>

<table class="meta" style="margin-top:10px">
    <tr><td class="k">Client</td><td>{{ $customer->company_name }}</td><td class="k">Sample date</td><td>{{ $sample->sample_date->format('d M Y') }}</td></tr>
    <tr><td class="k">Site / plant</td><td>{{ $site->name }} · {{ $plant->name }}</td><td class="k">Laboratory</td><td>{{ $sample->lab_name ?: '—' }}@if($sample->lab_sample_no) ({{ $sample->lab_sample_no }})@endif</td></tr>
    <tr><td class="k">Asset</td><td>{{ $asset->name }}</td><td class="k">Machine / oil hours</td><td>{{ $n($sample->machine_hours) }} / {{ $n($sample->oil_hours) }}</td></tr>
    <tr><td class="k">Sample point</td><td>{{ $point->name }} ({{ \App\Models\OilApplication::labelFor($sample->application) }})</td><td class="k">Oil changed</td><td>{{ $sample->oil_changed ? 'Yes' : 'No' }}</td></tr>
    <tr><td class="k">Oil</td><td>{{ $point->oilLabel() }}</td><td class="k">ISO 4406</td><td>{{ $sample->iso_code ?: '—' }}</td></tr>
</table>

<div class="sev"><strong>{{ \App\Models\OilSample::SEVERITIES[$sample->severity] ?? 'Not rated' }}</strong><br>{{ $sample->severity_reason }}</div>

@if($sample->interpretation)
    <h2>Interpretation</h2>
    <div class="text">{{ $sample->interpretation }}</div>
@endif
@if($sample->recommendations)
    <h2>Recommendations</h2>
    <div class="text">{{ $sample->recommendations }}</div>
@endif

@foreach(Parameters::CATEGORY_LABELS as $category => $label)
    @continue(! isset($groups[$category]))
    <h2>{{ $label }}</h2>
    <table class="vals">
        <colgroup><col style="width:38%"><col style="width:15%"><col style="width:13%"><col style="width:22%"><col style="width:12%"></colgroup>
        <thead><tr><th>Parameter</th><th class="num">Result</th><th class="num">Previous</th><th>Limits</th><th>Status</th></tr></thead>
        <tbody>
        @foreach($groups[$category] as $value)
            @php($change = $changes[$value->parameter] ?? null)
            <tr>
                <td>{{ $value->label() }}@if($source = Parameters::source($value->parameter, (string) $sample->application))<br><span class="muted small">Possible source: {{ $source }}</span>@endif</td>
                <td class="num"><strong>{{ $n($value->value) }}</strong> {{ $value->unit }}</td>
                <td class="num">@if($change){{ $n($change['previous']) }}@if($change['trend'] === 'worse') <span style="color:#b42318">{{ $change['change'] > 0 ? '▲' : '▼' }}</span>@elseif($change['trend'] === 'better') <span style="color:#067647">{{ $change['change'] > 0 ? '▲' : '▼' }}</span>@elseif($change['trend'] === 'changed') <span style="color:#667085">{{ $change['change'] > 0 ? '▲' : '▼' }}</span>@endif @else — @endif</td>
                <td class="small">
                    @if($value->caution_at !== null || $value->critical_at !== null){{ $n($value->caution_at) }} / {{ $n($value->critical_at) }}@endif
                    @if($value->limit_source)<br><span class="muted">{{ $value->limit_source }}</span>@endif
                </td>
                <td style="color:{{ $statusColour[$value->status] ?? '#101828' }}"><strong>{{ $statusLabel[$value->status] ?? $value->status }}</strong></td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endforeach

@if(! empty($sample->data_gaps))
    <h2>Limitations</h2>
    <ul class="small">@foreach($sample->data_gaps as $gap)<li>{{ $gap }}</li>@endforeach</ul>
@endif

<p class="small muted" style="margin-top:14px">
    Limits show caution / critical levels. Arrows show the move since the previous reading (red worse, green better, grey no limit to judge by){{ $previous ? ' of '.$previous->sample_date->format('d M Y') : '' }} (changes under 5% are ignored).
    Ratings are calculated from the configured limits, not by judgement. Possible sources are indications, not diagnoses.
    @if($sample->approver) Approved by {{ $sample->approver->name }}.@endif
</p>
@if($footer)<p class="small muted">{{ $footer }}</p>@endif
</body>
</html>
