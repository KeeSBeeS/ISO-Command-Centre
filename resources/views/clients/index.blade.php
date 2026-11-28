@extends('layouts.app')
@section('title','Clients | ISO Admin')
@section('page_title','Clients')
@section('content')
@php($user = auth()->user())
<div class="page-head">
    <div>
        <h2>{{ $showDeleted ? 'Deleted clients' : 'Clients' }}</h2>
        <p>{{ $user->hasPermission('clients.view_all') ? 'Every client, with its sites, plants and contacts.' : 'The clients you added, with their sites, plants and contacts.' }}</p>
    </div>
    @if($user->hasPermission('clients.create') && ! $showDeleted)
        <div class="actions"><a class="btn primary" href="{{ route('clients.create') }}"><x-icon name="plus" size="18" /> Add client</a></div>
    @endif
</div>

<div class="grid cols-4" style="margin-bottom:16px">
    <div class="card metric"><span>Clients</span><strong>{{ $stats['total'] }}</strong><small>{{ $stats['active'] }} active</small></div>
    <div class="card metric"><span>Sites</span><strong>{{ $stats['sites'] }}</strong></div>
    <div class="card metric"><span>Contacts</span><strong>{{ $stats['contacts'] }}</strong></div>
    <div class="card metric"><span>Your access</span><strong style="font-size:20px">{{ $user->hasPermission('clients.edit') ? 'Add, edit' . ($user->hasPermission('clients.delete') ? ' & delete' : '') : ($user->hasPermission('clients.create') ? 'Add only' : 'View only') }}</strong></div>
</div>

<div class="card" style="margin-bottom:16px">
    <form method="get" class="actions">
        <input type="search" name="search" value="{{ $search }}" placeholder="Search client, location, industry or site" aria-label="Search clients" style="flex:1 1 260px">
        <select name="status" aria-label="Status" style="flex:0 1 200px">
            <option value="">Active and inactive</option>
            <option value="active" @selected($status === 'active')>Active</option>
            <option value="inactive" @selected($status === 'inactive')>Inactive</option>
            @if($user->hasPermission('clients.restore'))<option value="deleted" @selected($status === 'deleted')>Deleted</option>@endif
        </select>
        <button class="btn" type="submit">Filter</button>
        @if($search || $status)<a class="btn" href="{{ route('clients.index') }}">Clear</a>@endif
    </form>
</div>

<div class="card flush">
    <div class="table-wrap" style="border:0;border-radius:0">
        <table>
            <thead><tr><th>Client</th><th>Where</th><th>What they do</th>@if($hierarchy)<th>Sites</th>@endif<th>Added by</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @forelse($customers as $customer)
                <tr>
                    <td><strong>{{ $customer->company_name }}</strong>@if($customer->customer_code)<br><span class="muted small">{{ $customer->customer_code }}</span>@endif</td>
                    <td>{{ $customer->location ?: '—' }}</td>
                    <td>{{ $customer->industry ?: '—' }}</td>
                    @if($hierarchy)<td>{{ $customer->sites_count }}</td>@endif
                    <td>{{ $customer->creator?->name ?? '—' }}<br><span class="muted small">{{ optional($customer->created_at)->format('d M Y') }}</span></td>
                    <td>
                        @if($showDeleted)<span class="pill danger">Deleted {{ optional($customer->deleted_at)->format('d M Y') }}</span>
                        @else<span class="pill {{ $customer->status === 'active' ? '' : 'off' }}">{{ ucfirst($customer->status) }}</span>@endif
                    </td>
                    <td><div class="actions right">
                        @if($showDeleted)
                            <form method="post" action="{{ route('clients.restore', ['type' => 'client', 'id' => $customer->id]) }}">@csrf<button class="btn" type="submit"><x-icon name="restore" size="18" /> Restore</button></form>
                        @else
                            <a class="btn" href="{{ route('clients.show', $customer) }}">Open</a>
                        @endif
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">{{ $showDeleted ? 'No deleted clients.' : ($search || $status ? 'No clients match.' : 'No clients yet.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="pagination">{{ $customers->links() }}</div>
@endsection
