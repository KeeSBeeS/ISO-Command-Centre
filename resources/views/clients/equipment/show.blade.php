@extends('layouts.app')
@section('title', $equipment->label().' | '.$asset->name)
@section('page_title','Installed equipment')
@section('content')
@php
    $user = auth()->user();
    // Only extra fields with a value; empty optional ones are on the edit form.
    $fields = $equipment->type?->fields->filter(fn ($f) => ($equipment->details[$f->key] ?? null) !== null && ($equipment->details[$f->key] ?? null) !== '') ?? collect();
@endphp
@include('clients._crumbs')
<div class="page-head">
    <div>
        <h2>{{ $equipment->label() }}</h2>
        <p>{{ $asset->name }} · <span class="pill {{ $equipment->status === 'active' ? '' : 'off' }}">{{ \App\Models\InstalledEquipment::STATUSES[$equipment->status] ?? $equipment->status }}</span> @include('clients._due')</p>
    </div>
    <div class="actions">
        @if($equipment->status === 'active' && $user->hasPermission('assets.service'))<a class="btn primary" href="{{ route('clients.services.create', [$customer, $equipment]) }}"><x-icon name="check" size="18" /> Record service</a>@endif
        @if($user->hasPermission('assets.edit'))<a class="btn" href="{{ route('clients.equipment.edit', [$customer, $equipment]) }}"><x-icon name="edit" size="18" /> Edit</a>@endif
    </div>
</div>

@if($equipment->replacedBy)
    <div class="alert info">Replaced on {{ optional($equipment->replacedBy->installed_on)->format('d M Y') }} by <a href="{{ route('clients.equipment.show', [$customer, $equipment->replacedBy]) }}">a new {{ strtolower($equipment->type?->name ?? 'item') }}</a>.</div>
@endif
@if($equipment->replaces)
    <div class="alert info">This replaced <a href="{{ route('clients.equipment.show', [$customer, $equipment->replaces]) }}">an earlier {{ strtolower($equipment->type?->name ?? 'item') }}</a>, whose history is kept.</div>
@endif

<div class="grid cols-2" style="margin-bottom:16px;align-items:start">
    <div class="card">
        <h3>Details</h3>
        <div class="kv-grid keep-2">
            <div class="kv"><span>Manufacturer / brand</span><strong>{{ $equipment->manufacturer ?: '—' }}</strong></div>
            <div class="kv"><span>Model / part number</span><strong>{{ $equipment->model ?: '—' }}</strong></div>
            <div class="kv"><span>Quantity</span><strong>{{ $equipment->quantity }}</strong></div>
            <div class="kv"><span>Supplied by us</span><strong>{{ $equipment->supplied_by_us ? 'Yes' : 'No' }}</strong></div>
            <div class="kv"><span>Installed</span><strong>{{ optional($equipment->installed_on)->format('d M Y') ?? '—' }}@if($equipment->installed_by) <span class="muted small">by {{ $equipment->installed_by }}</span>@endif</strong></div>
            <div class="kv"><span>Service every</span><strong>{{ $equipment->service_interval_days ? $equipment->service_interval_days.' days' : '—' }}</strong></div>
            <div class="kv"><span>Last service</span><strong>{{ optional($equipment->last_service_on)->format('d M Y') ?? '—' }}</strong></div>
            <div class="kv"><span>Next due</span><strong>{{ optional($equipment->next_service_due)->format('d M Y') ?? '—' }}</strong></div>
            @foreach($fields as $field)
                <div class="kv"><span>{{ $field->label }}</span><strong>{{ $field->display($equipment->details[$field->key] ?? null) }}</strong></div>
            @endforeach
        </div>
        @if($equipment->serial_numbers)<h4 style="margin:14px 0 4px">Serial number(s)</h4><p style="margin:0;white-space:pre-line;word-break:break-word">{{ $equipment->serial_numbers }}</p>@endif
        @if($equipment->notes)<h4 style="margin:14px 0 4px">Notes</h4><p style="margin:0">{!! nl2br(e($equipment->notes)) !!}</p>@endif
    </div>
    <div class="card">
        <h3>Photos</h3>
        @include('clients._photos', ['photos' => $equipment->photos, 'ownerType' => 'equipment', 'ownerId' => $equipment->id])
    </div>
</div>

<div class="card flush" style="margin-bottom:16px">
    <div class="card-head"><h3>Service history</h3><span class="muted small">Newest first</span></div>
    <div class="table-wrap" style="border:0;border-radius:0">
        <table>
            <thead><tr><th>Date</th><th>What was done</th><th>By</th><th>Notes</th><th>Photos</th><th></th></tr></thead>
            <tbody>
            @forelse($equipment->services as $service)
                <tr>
                    <td style="white-space:nowrap">{{ $service->serviced_on->format('d M Y') }}</td>
                    <td>{{ $service->actionLabel() }}</td>
                    <td>{{ $service->performed_by ?: '—' }}</td>
                    <td style="word-break:break-word">{{ $service->notes ?: '—' }}</td>
                    <td>
                        @foreach($service->photos as $photo)
                            <a href="{{ route('clients.photos.show', [$customer, $photo, 'full']) }}" target="_blank" rel="noopener" aria-label="Open service photo"><img src="{{ route('clients.photos.show', [$customer, $photo, 'thumb']) }}" alt="Service photo" loading="lazy" style="width:48px;height:48px;object-fit:cover;border-radius:8px;margin:2px"></a>
                        @endforeach
                    </td>
                    <td><div class="actions right">
                        @if($user->hasPermission('assets.delete'))
                            <form method="post" action="{{ route('clients.services.destroy', [$customer, $service]) }}" onsubmit="return confirm('Delete this service record?')">@csrf @method('DELETE')
                                <button class="btn danger" type="submit" aria-label="Delete service of {{ $service->serviced_on->format('d M Y') }}" title="Delete"><x-icon name="trash" size="16" /></button>
                            </form>
                        @endif
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No services recorded yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="grid cols-2" style="align-items:start">
    @if($equipment->status === 'active' && $user->hasPermission('assets.edit'))
        <div class="card">
            <h3>Replace with a new one</h3>
            <p class="muted small">Adds a new {{ strtolower($equipment->type?->name ?? 'item') }} with the same details. This one is marked Replaced and keeps its history.</p>
            <form method="post" action="{{ route('clients.equipment.replace', [$customer, $equipment]) }}">
                @csrf
                <div class="form-grid">
                    <div class="form-row"><label for="replaced_on">Replaced on</label><input id="replaced_on" type="date" name="replaced_on" value="{{ today()->format('Y-m-d') }}" max="{{ today()->format('Y-m-d') }}" required></div>
                    <div class="form-row"><label for="new_serials">New serial number(s)</label><input id="new_serials" type="text" name="serial_numbers" maxlength="2000"></div>
                </div>
                <button class="btn" type="submit" onclick="return confirm('Replace this item with a new one?')"><x-icon name="restore" size="18" /> Replace</button>
            </form>
        </div>
    @endif
    @if($user->hasPermission('assets.delete'))
        <div class="card">
            <h3>Delete equipment</h3>
            <p class="muted small">Use this for mistakes. For equipment that came off the asset, record a "Removed" service instead, so the history is kept.</p>
            <form method="post" action="{{ route('clients.equipment.destroy', [$customer, $equipment]) }}" onsubmit="return confirm('Delete this equipment?')">@csrf @method('DELETE')
                <button class="btn danger" type="submit"><x-icon name="trash" size="18" /> Delete</button>
            </form>
        </div>
    @endif
</div>
@endsection
