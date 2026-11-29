@extends('layouts.app')
@section('title', $asset->name.' | '.$customer->company_name)
@section('page_title','Asset')
@section('content')
@php($user = auth()->user())
@include('clients._crumbs')
<div class="page-head">
    <div>
        <h2>{{ $asset->name }}</h2>
        <p>{{ $asset->type?->name ?? 'Asset' }}@if($asset->area) · {{ $asset->area }}@endif · {{ $plant->name }} <span class="pill {{ $asset->status === 'in_service' ? '' : ($asset->status === 'out_of_service' ? 'warn' : 'off') }}">{{ $asset->statusLabel() }}</span></p>
    </div>
    <div class="actions">
        @if($user->hasPermission('assets.edit'))<a class="btn" href="{{ route('clients.assets.edit', [$customer, $asset]) }}"><x-icon name="edit" size="18" /> Edit</a>@endif
        @if($user->hasPermission('assets.create'))<a class="btn primary" href="{{ route('clients.equipment.create', [$customer, $asset]) }}"><x-icon name="plus" size="18" /> Add equipment</a>@endif
    </div>
</div>

<div class="grid cols-2" style="margin-bottom:16px;align-items:start">
    <div class="card">
        <h3>Details</h3>
        <div class="kv-grid keep-2">
            <div class="kv"><span>Manufacturer</span><strong>{{ $asset->manufacturer ?: '—' }}</strong></div>
            <div class="kv"><span>Model</span><strong>{{ $asset->model ?: '—' }}</strong></div>
            <div class="kv"><span>Serial number</span><strong>{{ $asset->serial_number ?: '—' }}</strong></div>
            <div class="kv"><span>Criticality</span><strong>{{ \App\Models\ClientAsset::CRITICALITY[$asset->criticality] ?? '—' }}</strong></div>
        </div>
        @if($asset->notes)<p style="margin-bottom:0">{!! nl2br(e($asset->notes)) !!}</p>@endif
        <p class="muted small" style="margin:12px 0 0">Added by {{ $asset->creator?->name ?? 'unknown' }} on {{ optional($asset->created_at)->format('d M Y') }}</p>
    </div>
    <div class="card">
        <h3>Photos</h3>
        @include('clients._photos', ['photos' => $asset->photos, 'ownerType' => 'asset', 'ownerId' => $asset->id])
    </div>
</div>

<div class="card flush">
    <div class="card-head"><h3>Installed equipment</h3><span class="muted small">What we fit or service on this asset</span></div>
    <div class="table-wrap" style="border:0;border-radius:0">
        <table>
            <thead><tr><th>Equipment</th><th>Make / part</th><th>Serial</th><th>Qty</th><th>Last service</th><th>Next due</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($asset->equipment as $equipment)
                <tr @if($equipment->status !== 'active') class="muted" @endif>
                    <td><strong>{{ $equipment->type?->name ?? 'Equipment' }}</strong>@if($equipment->position)<br><span class="muted small">{{ $equipment->position }}</span>@endif</td>
                    <td>{{ collect([$equipment->manufacturer, $equipment->model])->filter()->implode(' ') ?: '—' }}</td>
                    <td style="word-break:break-word">{{ \Illuminate\Support\Str::limit($equipment->serial_numbers ?: '—', 40) }}</td>
                    <td>{{ $equipment->quantity }}</td>
                    <td>{{ optional($equipment->last_service_on)->format('d M Y') ?? '—' }}</td>
                    <td>@include('clients._due')</td>
                    <td><span class="pill {{ $equipment->status === 'active' ? '' : 'off' }}">{{ \App\Models\InstalledEquipment::STATUSES[$equipment->status] ?? $equipment->status }}</span></td>
                    <td><div class="actions right" style="flex-wrap:nowrap">
                        @if($equipment->status === 'active' && $user->hasPermission('assets.service'))<a class="btn" style="white-space:nowrap" href="{{ route('clients.services.create', [$customer, $equipment]) }}" title="Record a service" aria-label="Record a service of {{ $equipment->label() }}"><x-icon name="check" size="16" /> Service</a>@endif
                        <a class="btn" href="{{ route('clients.equipment.show', [$customer, $equipment]) }}">Open</a>
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="8" class="muted">No equipment recorded on this asset yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

@if($user->hasPermission('assets.delete'))
    <div class="card" style="margin-top:16px">
        <h3>Delete asset</h3>
        <p class="muted small">Hides the asset with its equipment, services and photos. It can be restored from the client page.</p>
        <form method="post" action="{{ route('clients.assets.destroy', [$customer, $asset]) }}" onsubmit="return confirm('Delete {{ addslashes($asset->name) }}?')">@csrf @method('DELETE')
            <button class="btn danger" type="submit"><x-icon name="trash" size="18" /> Delete asset</button>
        </form>
    </div>
@endif
@endsection
