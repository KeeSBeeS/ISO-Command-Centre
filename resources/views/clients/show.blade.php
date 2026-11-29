@extends('layouts.app')
@section('title', $customer->company_name.' | ISO Admin')
@section('page_title','Client')
@push('head')
<style>
    .client-sites { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; align-items: start; }
    .client-site .card-head p { margin: 4px 0 0; }
    .client-site h3.site-title { font-size: 18px; }
    .client-block { border-top: 1px solid var(--line); padding: 14px 20px; }
    .client-block:first-of-type { border-top: 0; }
    .client-block-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; }
    .client-block-head h4 { margin: 0; font-size: 15px; display: flex; align-items: center; gap: 8px; }
    .client-block.plant { background: var(--bg-soft); }
    .client-contacts { list-style: none; margin: 0; padding: 0; display: grid; gap: 10px; }
    .client-contact { background: var(--panel); border: 1px solid var(--line); border-radius: var(--radius); padding: 10px 12px; display: grid; gap: 6px; }
    .client-contact.left { opacity: .65; }
    .client-contact-main { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .client-contact-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }
    .client-contact-actions { display: flex; gap: 6px; flex: none; }
    .client-contact-actions form { margin: 0; }
    .client-icon-btn { width: 40px; height: 40px; min-height: 40px; padding: 0; justify-content: center; }
    .client-contact.left .client-contact-actions { opacity: 1; }
    .client-contact-ways { display: flex; flex-wrap: wrap; gap: 6px 16px; }
    .client-contact-ways a { display: inline-flex; align-items: center; gap: 6px; min-height: 32px; word-break: break-all; }
    .client-empty { margin: 0; color: var(--muted); font-size: 14px; }
    @media (max-width: 1080px) { .client-sites { grid-template-columns: minmax(0, 1fr); } }
    @media (max-width: 560px) { .client-block { padding: 12px 14px; } }
</style>
@endpush
@section('content')
@php
    $user = auth()->user();
    $canCreate = $user->hasPermission('clients.create');
    $canEdit = $user->hasPermission('clients.edit');
    $canDelete = $user->hasPermission('clients.delete');
@endphp
<div class="page-head">
    <div>
        <h2>{{ $customer->company_name }}</h2>
        <p>
            {{ $customer->location ?: 'Location not captured' }} · {{ $customer->industry ?: 'Industry not captured' }}
            @if($customer->status !== 'active')<span class="pill off">Inactive</span>@endif
        </p>
        <p class="small">Added by {{ $customer->creator?->name ?? 'unknown' }} on {{ optional($customer->created_at)->format('d M Y') }}</p>
    </div>
    <div class="actions">
        <a class="btn" href="{{ route('clients.index') }}">All clients</a>
        @if($canEdit)
            <a class="btn" href="{{ route('clients.history', $customer) }}"><x-icon name="history" size="18" /> History</a>
            <a class="btn" href="{{ route('clients.edit', $customer) }}"><x-icon name="edit" size="18" /> Edit</a>
        @endif
        @if($canCreate)<a class="btn primary" href="{{ route('clients.sites.create', $customer) }}"><x-icon name="plus" size="18" /> Add site</a>@endif
    </div>
</div>

@if($customer->notes)<div class="alert info">{!! nl2br(e($customer->notes)) !!}</div>@endif

@if($customer->hasEarlierDetails())
    <details class="card" style="margin-bottom:16px">
        <summary><strong>Earlier details</strong> <span class="muted small">captured before sites and contacts existed</span></summary>
        <div class="kv-grid" style="margin-top:12px">
            @if($customer->customer_code)<div class="kv"><span>Customer code</span><strong>{{ $customer->customer_code }}</strong></div>@endif
            @if($customer->contact_person)<div class="kv"><span>Contact person</span><strong>{{ $customer->contact_person }}</strong></div>@endif
            @if($customer->phone)<div class="kv"><span>Phone</span><strong>{{ $customer->phone }}</strong></div>@endif
            @if($customer->email)<div class="kv"><span>Email</span><strong>{{ $customer->email }}</strong></div>@endif
            @if($customer->address)<div class="kv"><span>Address</span><strong>{!! nl2br(e($customer->address)) !!}</strong></div>@endif
        </div>
    </details>
@endif

@if($sites->isEmpty())
    <div class="card">
        <h3>No sites yet</h3>
        <p class="muted">Sites are the client's physical locations, such as a mine or a factory. Add the first one to start adding plants and contacts.</p>
        @if($canCreate)<a class="btn primary" href="{{ route('clients.sites.create', $customer) }}"><x-icon name="plus" size="18" /> Add site</a>@endif
    </div>
@else
    <div class="client-sites">
        @foreach($sites as $site)
            <section class="card flush client-site" id="site-{{ $site->id }}" aria-labelledby="site-title-{{ $site->id }}">
                <div class="card-head">
                    <div>
                        <h3 class="site-title" id="site-title-{{ $site->id }}">{{ $site->name }}</h3>
                        <p class="muted small"><x-icon name="pin" size="16" /> {{ $site->locationLabel() }} · <a href="{{ $site->mapUrl() }}" target="_blank" rel="noopener">Open map</a></p>
                    </div>
                    <div class="actions">
                        @if($canCreate)<a class="btn" href="{{ route('clients.plants.create', [$customer, $site]) }}"><x-icon name="plus" size="16" /> Plant</a>@endif
                        @if($canEdit)<a class="btn" href="{{ route('clients.sites.edit', [$customer, $site]) }}" aria-label="Edit site {{ $site->name }}"><x-icon name="edit" size="16" /> Edit</a>@endif
                        @if($canDelete)
                            <form method="post" action="{{ route('clients.sites.destroy', [$customer, $site]) }}" onsubmit="return confirm('Delete the site {{ addslashes($site->name) }} with its plants and contacts?')">@csrf @method('DELETE')
                                <button class="btn danger" type="submit" aria-label="Delete site {{ $site->name }}"><x-icon name="trash" size="16" /> Delete</button>
                            </form>
                        @endif
                    </div>
                </div>

                <div class="client-block">
                    <div class="client-block-head">
                        <h4>Site-wide contacts</h4>
                        @if($canCreate)<a class="btn" href="{{ route('clients.contacts.create', [$customer, $site]) }}"><x-icon name="plus" size="16" /> Contact</a>@endif
                    </div>
                    @if($site->siteContacts->isEmpty())
                        <p class="client-empty">No site-wide contacts yet.</p>
                    @else
                        <ul class="client-contacts">
                            @foreach($site->siteContacts as $contact)
                                @include('clients._contact')
                            @endforeach
                        </ul>
                    @endif
                </div>

                @forelse($site->plants as $plant)
                    <div class="client-block plant" id="plant-{{ $plant->id }}">
                        <div class="client-block-head">
                            <h4><x-icon name="factory" size="18" /> <a href="{{ route('clients.plants.show', [$customer, $plant]) }}">{{ $plant->name }}</a>
                                @isset($plant->assets_count)<span class="pill info" title="Assets on this plant">{{ $plant->assets_count }} {{ \Illuminate\Support\Str::plural('asset', $plant->assets_count) }}</span>@endisset
                            </h4>
                            <div class="actions">
                                @if($canCreate)<a class="btn" href="{{ route('clients.contacts.create', [$customer, $site, 'plant' => $plant->id]) }}"><x-icon name="plus" size="16" /> Contact</a>@endif
                                @if($canEdit)<a class="btn" href="{{ route('clients.plants.edit', [$customer, $plant]) }}" aria-label="Edit plant {{ $plant->name }}"><x-icon name="edit" size="16" /> Edit</a>@endif
                                @if($canDelete)
                                    <form method="post" action="{{ route('clients.plants.destroy', [$customer, $plant]) }}" onsubmit="return confirm('Delete the plant {{ addslashes($plant->name) }} with its contacts?')">@csrf @method('DELETE')
                                        <button class="btn danger" type="submit" aria-label="Delete plant {{ $plant->name }}"><x-icon name="trash" size="16" /> Delete</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                        @if($plant->description)<p class="muted small" style="margin:0 0 8px">{{ $plant->description }}</p>@endif
                        @if($plant->contacts->isEmpty())
                            <p class="client-empty">No plant contacts yet.</p>
                        @else
                            <ul class="client-contacts">
                                @foreach($plant->contacts as $contact)
                                    @include('clients._contact')
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @empty
                    <div class="client-block plant"><p class="client-empty">No plants on this site yet.</p></div>
                @endforelse
            </section>
        @endforeach
    </div>
@endif

@if($deleted->isNotEmpty())
    <div class="card flush" style="margin-top:16px">
        <div class="card-head"><h3>Deleted from this client</h3><span class="muted small">Only people who can restore see this</span></div>
        <div class="table-wrap" style="border:0;border-radius:0">
            <table>
                <thead><tr><th>What</th><th>Name</th><th>Deleted</th><th></th></tr></thead>
                <tbody>
                @foreach($deleted as $row)
                    <tr>
                        <td>{{ ['sample_point' => 'Sample point', 'oil_sample' => 'Oil reading'][$row['type']] ?? ucfirst($row['type']) }}</td>
                        <td>{{ $row['label'] }}</td>
                        <td>{{ optional($row['model']->deleted_at)->format('d M Y H:i') }}</td>
                        <td><div class="actions right"><form method="post" action="{{ route('clients.restore', ['type' => $row['type'], 'id' => $row['model']->id]) }}">@csrf<button class="btn" type="submit"><x-icon name="restore" size="16" /> Restore</button></form></div></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

@if($canDelete)
    <div class="card" style="margin-top:16px">
        <h3>Delete client</h3>
        <p class="muted small">Hides the client with all its sites, plants and contacts. It can be restored from the deleted clients list.</p>
        <form method="post" action="{{ route('clients.destroy', $customer) }}" onsubmit="return confirm('Delete {{ addslashes($customer->company_name) }}?')">@csrf @method('DELETE')
            <button class="btn danger" type="submit"><x-icon name="trash" size="18" /> Delete client</button>
        </form>
    </div>
@endif
@endsection
