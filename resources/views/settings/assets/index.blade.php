@extends('layouts.app')
@section('title','Asset settings | ISO Admin')
@section('page_title','Asset settings')
@section('content')
<div class="page-head"><div><h2>Asset settings</h2><p>The lists used when adding assets and equipment. Removing an entry that's in use only hides it, so nothing recorded is lost.</p></div></div>
<div class="grid cols-2" style="align-items:start">
    <div class="card flush">
        <div class="card-head"><h3>Asset types</h3><span class="muted small">Kinds of client machines</span></div>
        <div class="table-wrap" style="border:0;border-radius:0">
            <table>
                <thead><tr><th>Type</th><th>Assets</th><th></th></tr></thead>
                <tbody>
                @foreach($assetTypes as $type)
                    <tr @unless($type->is_active) class="muted" @endunless>
                        <td>
                            <form method="post" action="{{ route('asset_settings.asset_types.update', $type) }}" class="actions" style="flex-wrap:nowrap">@csrf @method('PUT')
                                <input type="text" name="name" value="{{ $type->name }}" required maxlength="120" aria-label="Name of {{ $type->name }}" style="min-width:0;flex:1">
                                <input type="hidden" name="sort_order" value="{{ $type->sort_order }}">
                                <label class="check" title="Shown in the list"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($type->is_active) aria-label="{{ $type->name }} in use"><span class="small">In use</span></label>
                                <button class="btn" type="submit">Save</button>
                            </form>
                        </td>
                        <td>{{ $type->assets_count }}</td>
                        <td><form method="post" action="{{ route('asset_settings.asset_types.destroy', $type) }}" onsubmit="return confirm('Remove {{ addslashes($type->name) }}?')">@csrf @method('DELETE')<button class="btn danger" type="submit" aria-label="Remove {{ $type->name }}" title="Remove"><x-icon name="trash" size="16" /></button></form></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <form method="post" action="{{ route('asset_settings.asset_types.store') }}" class="actions" style="padding:16px 20px">@csrf
            <input type="text" name="name" placeholder="New asset type" required maxlength="120" aria-label="New asset type" style="flex:1 1 200px">
            <button class="btn primary" type="submit"><x-icon name="plus" size="18" /> Add</button>
        </form>
    </div>

    <div class="card flush">
        <div class="card-head"><h3>Equipment types</h3><span class="muted small">What we fit or service, with extra fields per type</span></div>
        <div class="table-wrap" style="border:0;border-radius:0">
            <table>
                <thead><tr><th>Type</th><th>Extra fields</th><th>In use</th><th></th></tr></thead>
                <tbody>
                @foreach($equipmentTypes as $type)
                    <tr @unless($type->is_active) class="muted" @endunless>
                        <td><strong>{{ $type->name }}</strong>@unless($type->is_active) <span class="pill off">Hidden</span>@endunless</td>
                        <td>{{ $type->fields_count }}</td>
                        <td>{{ $type->equipment_count }}</td>
                        <td><div class="actions right"><a class="btn" href="{{ route('asset_settings.equipment_types.edit', $type) }}"><x-icon name="edit" size="16" /> Fields</a></div></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <form method="post" action="{{ route('asset_settings.equipment_types.store') }}" class="actions" style="padding:16px 20px">@csrf
            <input type="text" name="name" placeholder="New equipment type" required maxlength="120" aria-label="New equipment type" style="flex:1 1 200px">
            <button class="btn primary" type="submit"><x-icon name="plus" size="18" /> Add</button>
        </form>
    </div>
</div>
@endsection
