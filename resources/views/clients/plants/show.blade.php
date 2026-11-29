@extends('layouts.app')
@section('title', $plant->name.' | '.$customer->company_name)
@section('page_title','Plant')
@section('content')
@php
    $user = auth()->user();
    $canView = $user->hasPermission('assets.view');
    $dueCount = fn ($asset) => $asset->equipment->filter(fn ($e) => in_array($e->dueState(), ['overdue', 'soon'], true))->count();
    $overdueCount = fn ($asset) => $asset->equipment->filter(fn ($e) => $e->dueState() === 'overdue')->count();
@endphp
@include('clients._crumbs', ['asset' => null])
<div class="page-head">
    <div>
        <h2>{{ $plant->name }}</h2>
        <p>{{ $site->name }} · {{ $site->locationLabel() }}@if($plant->description) · {{ $plant->description }}@endif</p>
    </div>
    <div class="actions">
        @if($user->hasPermission('clients.edit'))<a class="btn" href="{{ route('clients.plants.edit', [$customer, $plant]) }}"><x-icon name="edit" size="18" /> Edit plant</a>@endif
        @if($user->hasPermission('oil.create') && \Illuminate\Support\Facades\Schema::hasTable('oil_samples'))<a class="btn" href="{{ route('oil.start', [$customer, $plant]) }}"><x-icon name="oil" size="18" /> Add oil analysis</a>@endif
        @if($user->hasPermission('assets.create') && \Illuminate\Support\Facades\Route::has('clients.assets.create'))<a class="btn primary" href="{{ route('clients.assets.create', [$customer, $plant]) }}"><x-icon name="plus" size="18" /> Add asset</a>@endif
    </div>
</div>

@if($canView)
    <div class="grid cols-4" style="margin-bottom:16px">
        <div class="card metric"><span>Assets</span><strong>{{ $assets->count() }}</strong></div>
        <div class="card metric"><span>Installed equipment</span><strong>{{ $assets->sum(fn ($a) => $a->equipment->sum('quantity')) }}</strong></div>
        <div class="card metric"><span>Service due soon</span><strong>{{ $assets->sum(fn ($a) => $a->equipment->filter(fn ($e) => $e->dueState() === 'soon')->count()) }}</strong></div>
        <div class="card metric"><span>Overdue</span><strong @if($assets->sum($overdueCount)) style="color:var(--danger)" @endif>{{ $assets->sum($overdueCount) }}</strong></div>
    </div>

    @forelse($areas as $area => $areaAssets)
        <div class="card flush" style="margin-bottom:16px">
            <div class="card-head"><h3>{{ $area !== '' ? $area : ($areas->count() > 1 ? 'No area' : 'Assets') }}</h3><span class="muted small">{{ $areaAssets->count() }} {{ \Illuminate\Support\Str::plural('asset', $areaAssets->count()) }}</span></div>
            <div class="table-wrap" style="border:0;border-radius:0">
                <table>
                    <thead><tr><th>Asset</th><th>Type</th><th>Make / model</th><th>Criticality</th><th>Status</th><th>Equipment</th><th>Service</th><th></th></tr></thead>
                    <tbody>
                    @foreach($areaAssets as $asset)
                        <tr>
                            <td><strong>{{ $asset->name }}</strong>@if($asset->serial_number)<br><span class="muted small">S/N {{ $asset->serial_number }}</span>@endif</td>
                            <td>{{ $asset->type?->name ?? '—' }}</td>
                            <td>{{ collect([$asset->manufacturer, $asset->model])->filter()->implode(' ') ?: '—' }}</td>
                            <td>{{ $asset->criticality ?: '—' }}</td>
                            <td><span class="pill {{ $asset->status === 'in_service' ? '' : ($asset->status === 'out_of_service' ? 'warn' : 'off') }}">{{ $asset->statusLabel() }}</span></td>
                            <td>{{ $asset->equipment->count() }}</td>
                            <td>
                                @if($overdueCount($asset))<span class="pill danger">{{ $overdueCount($asset) }} overdue</span>
                                @elseif($dueCount($asset))<span class="pill warn">{{ $dueCount($asset) }} due soon</span>
                                @else<span class="muted">—</span>@endif
                            </td>
                            <td><div class="actions right"><a class="btn" href="{{ route('clients.assets.show', [$customer, $asset]) }}">Open</a></div></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <div class="card">
            <h3>No assets yet</h3>
            <p class="muted">Assets are the client's machines on this plant, such as Mill A or a conveyor drive. Add them, then the equipment we fit or service on each one.</p>
            @if($user->hasPermission('assets.create'))<a class="btn primary" href="{{ route('clients.assets.create', [$customer, $plant]) }}"><x-icon name="plus" size="18" /> Add asset</a>@endif
        </div>
    @endforelse
@endif

<div class="card">
    <div class="card-head"><h3>Plant contacts</h3>
        @if($user->hasPermission('clients.create'))<a class="btn" href="{{ route('clients.contacts.create', [$customer, $site, 'plant' => $plant->id]) }}"><x-icon name="plus" size="16" /> Contact</a>@endif
    </div>
    @if($plant->contacts->isEmpty())
        <p class="muted small" style="margin:0">No plant contacts yet. Site-wide contacts are on the <a href="{{ route('clients.show', $customer) }}#site-{{ $site->id }}">client page</a>.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead><tr><th>Name</th><th>Role</th><th>Phone</th><th>Email</th></tr></thead>
                <tbody>
                @foreach($plant->contacts as $contact)
                    <tr @if($contact->hasLeft()) class="muted" @endif>
                        <td><strong>{{ $contact->fullName() }}</strong>@if($contact->hasLeft()) <span class="pill off">Left</span>@endif</td>
                        <td>{{ $contact->role?->name ?? '—' }}</td>
                        <td>@foreach(array_filter([$contact->phone, $contact->mobile]) as $number)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $number) }}">{{ $number }}</a><br>@endforeach</td>
                        <td style="word-break:break-all">@if($contact->email)<a href="mailto:{{ $contact->email }}">{{ $contact->email }}</a>@else — @endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
