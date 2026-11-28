@extends('layouts.app')
@section('title', ($role->exists ? 'Edit contact role' : 'Add contact role').' | ISO Admin')
@section('page_title', $role->exists ? 'Edit contact role' : 'Add contact role')
@section('content')
@php($required = old('required_fields', $role->required_fields ?? []))
<div class="page-head"><div><h2>{{ $role->exists ? 'Edit '.$role->name : 'Add a contact role' }}</h2><p>Changes apply to contacts added or edited from now on.</p></div></div>
<form method="post" action="{{ $role->exists ? route('contact_roles.update', $role) : route('contact_roles.store') }}">
    @csrf @if($role->exists) @method('PUT') @endif
    <div class="card" style="max-width:880px">
        <div class="form-grid">
            <div class="form-row"><label for="name">Role name</label><input id="name" type="text" name="name" value="{{ old('name', $role->name) }}" required maxlength="120"></div>
            <div class="form-row">
                <label for="applies_to">Used for</label>
                <select id="applies_to" name="applies_to" required>
                    @foreach(\App\Models\ContactRole::APPLIES_TO as $value => $label)
                        <option value="{{ $value }}" @selected(old('applies_to', $role->applies_to) === $value)>{{ $label }} contacts</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="form-row">
            <label>Required besides first name</label>
            <div class="checkbox-grid">
                @foreach(\App\Models\ContactRole::FIELDS as $field => $label)
                    <label class="check"><input type="checkbox" name="required_fields[]" value="{{ $field }}" @checked(in_array($field, $required, true))><span>{{ $label }}</span></label>
                @endforeach
            </div>
        </div>
        <div class="form-row">
            <label class="check"><input type="hidden" name="needs_contact_method" value="0"><input type="checkbox" name="needs_contact_method" value="1" @checked(old('needs_contact_method', $role->needs_contact_method))><span>Needs at least one of phone, mobile or email</span></label>
        </div>
        <div class="form-grid">
            <div class="form-row"><label for="sort_order">Order in the list</label><input id="sort_order" type="number" name="sort_order" min="0" max="10000" value="{{ old('sort_order', $role->sort_order) }}" required></div>
            <div class="form-row">
                <label class="check" style="margin-top:28px"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $role->is_active))><span>In use (hidden roles stay on existing contacts)</span></label>
            </div>
        </div>
        <div class="actions">
            <button class="btn primary" type="submit">{{ $role->exists ? 'Save role' : 'Add role' }}</button>
            <a class="btn" href="{{ route('contact_roles.index') }}">Cancel</a>
        </div>
    </div>
</form>
@endsection
