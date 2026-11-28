{{-- Where you are: client › site › plant › asset. --}}
<nav class="crumbs small" aria-label="Breadcrumb">
    <a href="{{ route('clients.show', $customer) }}">{{ $customer->company_name }}</a>
    @isset($site)<span aria-hidden="true">›</span> <a href="{{ route('clients.show', $customer) }}#site-{{ $site->id }}">{{ $site->name }}</a>@endisset
    @isset($plant)<span aria-hidden="true">›</span> <a href="{{ route('clients.plants.show', [$customer, $plant]) }}">{{ $plant->name }}</a>@endisset
    @isset($asset)@if($asset->exists)<span aria-hidden="true">›</span> <a href="{{ route('clients.assets.show', [$customer, $asset]) }}">{{ $asset->name }}</a>@endif @endisset
</nav>
@once
@push('head')
<style>
    .crumbs { display: flex; flex-wrap: wrap; gap: 4px 8px; align-items: center; margin-bottom: 6px; color: var(--muted); }
    .crumbs a { color: var(--muted); }
    .crumbs a:hover { color: var(--brand); }
    /* Short details stay two across on phones, so a page isn't one long column. */
    @media (max-width: 560px) {
        .kv-grid.keep-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
        .kv-grid.keep-2 .kv { padding: 10px 12px; }
        .kv-grid.keep-2 .kv strong { font-size: 15px; }
    }
</style>
@endpush
@endonce
