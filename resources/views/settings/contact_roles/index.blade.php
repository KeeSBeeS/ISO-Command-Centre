@extends('layouts.app')
@section('title','Contact roles | ISO Admin')
@section('page_title','Contact roles')
@section('content')
<div class="page-head">
    <div><h2>Contact roles</h2><p>Picked first when adding a client contact. Each role decides which details are required.</p></div>
    <div class="actions"><a class="btn primary" href="{{ route('contact_roles.create') }}"><x-icon name="plus" size="18" /> Add role</a></div>
</div>
<div class="card flush">
    <div class="table-wrap" style="border:0;border-radius:0">
        <table>
            <thead><tr><th>Role</th><th>Used for</th><th>Required besides first name</th><th>Contacts</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @foreach($roles as $role)
                <tr>
                    <td><strong>{{ $role->name }}</strong></td>
                    <td>{{ \App\Models\ContactRole::APPLIES_TO[$role->applies_to] ?? $role->applies_to }}</td>
                    <td>
                        {{ collect($role->required_fields ?? [])->map(fn ($f) => \App\Models\ContactRole::FIELDS[$f] ?? $f)->implode(', ') ?: '—' }}
                        @if($role->needs_contact_method)<br><span class="muted small">and a phone, mobile or email</span>@endif
                    </td>
                    <td>{{ $role->contacts_count }}</td>
                    <td><span class="pill {{ $role->is_active ? '' : 'off' }}">{{ $role->is_active ? 'In use' : 'Hidden' }}</span></td>
                    <td><div class="actions right"><a class="btn" href="{{ route('contact_roles.edit', $role) }}"><x-icon name="edit" size="16" /> Edit</a></div></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
