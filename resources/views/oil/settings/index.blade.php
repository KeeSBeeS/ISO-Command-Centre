@extends('layouts.app')
@section('title','Oil settings | ISO Admin')
@section('page_title','Oil settings')
@section('content')
@php
    use App\Oil\Parameters;
    use App\Models\OilLimit;
    $n = fn ($v) => $v === null ? '' : \App\Oil\OilEvaluator::number((float) $v);
@endphp
<div class="page-head"><div><h2>Oil settings</h2><p>Limits decide every rating. Changes apply to readings saved from now on; approved reports keep the limits they were judged with.</p></div></div>

<div class="actions" style="margin-bottom:16px" aria-label="Applications">
    @foreach($applications as $app)
        <a class="btn {{ $app->code === $application ? 'primary' : '' }}" href="{{ route('oil.settings.index', ['application' => $app->code]) }}">{{ $app->label }}@unless($app->is_active) (hidden)@endunless</a>
    @endforeach
</div>

<div class="card flush" style="margin-bottom:16px">
    <div class="card-head"><h3>Limits for {{ $applications->firstWhere('code', $application)?->label ?? $application }}</h3><span class="muted small">Client rows override the default for that client only</span></div>
    <div class="table-wrap" style="border:0;border-radius:0">
        <table>
            <thead><tr><th>Parameter</th><th>For</th><th>Limits</th><th>Source</th><th></th></tr></thead>
            <tbody>
            @forelse($limits as $limit)
                <tr>
                    <td><strong>{{ Parameters::label($limit->parameter) }}</strong><br><span class="muted small">{{ Parameters::CATEGORY_LABELS[$limit->category] ?? $limit->category }} · {{ $limit->unit }}</span></td>
                    <td>{{ $limit->customer?->company_name ?? 'Everyone' }}</td>
                    <td>{{ $limit->describe() }}<br><span class="muted small">{{ OilLimit::DIRECTIONS[$limit->direction] ?? $limit->direction }}</span></td>
                    <td class="small">{{ $limit->source }}@if($limit->notes)<br><span class="muted">{{ $limit->notes }}</span>@endif</td>
                    <td>
                        <details class="limit-edit">
                            <summary class="btn" aria-label="Edit limit for {{ Parameters::label($limit->parameter) }}"><x-icon name="edit" size="16" /> Edit</summary>
                            <form method="post" action="{{ route('oil.settings.limits.update', $limit) }}" class="limit-form">@csrf @method('PUT')
                                @include('oil.settings._limit_fields', ['limit' => $limit, 'prefix' => 'l'.$limit->id])
                                <div class="actions"><button class="btn primary" type="submit">Save</button></div>
                            </form>
                            <form method="post" action="{{ route('oil.settings.limits.destroy', $limit) }}" onsubmit="return confirm('Remove this limit?')" style="margin-top:8px">@csrf @method('DELETE')<button class="btn danger" type="submit"><x-icon name="trash" size="16" /> Remove</button></form>
                        </details>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No limits for this application yet. Readings on it are only listed, not rated.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="grid cols-2" style="align-items:start">
    <div class="card">
        <h3>Add a limit</h3>
        <form method="post" action="{{ route('oil.settings.limits.store') }}">@csrf
            <input type="hidden" name="application" value="{{ $application }}">
            <div class="form-grid">
                <div class="form-row">
                    <label for="new-parameter">Parameter</label>
                    <select id="new-parameter" name="parameter" required>
                        @foreach(Parameters::grouped() as $category => $parameters)
                            <optgroup label="{{ Parameters::CATEGORY_LABELS[$category] }}">@foreach($parameters as $p)<option value="{{ $p }}">{{ Parameters::label($p) }}</option>@endforeach</optgroup>
                        @endforeach
                    </select>
                </div>
                <div class="form-row">
                    <label for="new-customer">For</label>
                    <select id="new-customer" name="customer_id"><option value="">Everyone (default)</option>@foreach($customers as $c)<option value="{{ $c->id }}">{{ $c->company_name }} only</option>@endforeach</select>
                </div>
            </div>
            @include('oil.settings._limit_fields', ['limit' => new OilLimit(['direction' => 'upper']), 'prefix' => 'new'])
            <p class="muted small">Saving a limit that already exists for the same parameter and client replaces it.</p>
            <button class="btn primary" type="submit"><x-icon name="plus" size="18" /> Add limit</button>
        </form>
    </div>

    <div class="stack">
        <div class="card">
            <h3>Report letterhead</h3>
            <form method="post" action="{{ route('oil.settings.report') }}" enctype="multipart/form-data">@csrf
                @if($letterhead)
                    <img src="{{ route('oil.settings.letterhead') }}" alt="Current letterhead" style="max-width:100%;border:1px solid var(--line);border-radius:8px;margin-bottom:8px">
                    <label class="check" style="margin-bottom:12px"><input type="checkbox" name="remove_letterhead" value="1"><span>Remove the letterhead</span></label>
                @endif
                <div class="form-row"><label for="letterhead">{{ $letterhead ? 'Replace with' : 'Upload' }} a letterhead image (PNG or JPG, full page width)</label><input id="letterhead" type="file" name="letterhead" accept="image/png,image/jpeg"></div>
                <div class="form-row"><label for="footer">Footer text on every report</label><textarea id="footer" name="footer" rows="3" maxlength="1000" placeholder="e.g. company registration, contact details, disclaimer">{{ $footer }}</textarea></div>
                <button class="btn primary" type="submit">Save report settings</button>
            </form>
        </div>
        <div class="card">
            <h3>Applications</h3>
            @foreach($applications as $app)
                <form method="post" action="{{ route('oil.settings.applications.update', $app) }}" class="actions" style="flex-wrap:nowrap;margin-bottom:8px">@csrf @method('PUT')
                    <input type="text" name="label" value="{{ $app->label }}" required maxlength="120" aria-label="Name of {{ $app->label }}" style="flex:1;min-width:0">
                    <label class="check" title="Offered for new sample points"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($app->is_active) aria-label="{{ $app->label }} in use"><span class="small">In use</span></label>
                    <button class="btn" type="submit">Save</button>
                </form>
            @endforeach
            <form method="post" action="{{ route('oil.settings.applications.store') }}" class="actions" style="margin-top:12px">@csrf
                <input type="text" name="label" placeholder="New application" required maxlength="120" aria-label="New application" style="flex:1 1 180px">
                <button class="btn primary" type="submit"><x-icon name="plus" size="18" /> Add</button>
            </form>
        </div>
    </div>
</div>
@push('head')
<style>
    .limit-edit > summary { list-style: none; }
    .limit-edit > summary::-webkit-details-marker { display: none; }
    .limit-edit[open] .limit-form { margin-top: 10px; min-width: 260px; }
</style>
@endpush
@endsection
