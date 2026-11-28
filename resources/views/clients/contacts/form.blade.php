@extends('layouts.app')
@section('title', ($contact->exists ? 'Edit contact' : 'Add contact').' | ISO Admin')
@section('page_title', $contact->exists ? 'Edit contact' : 'Add contact')
@section('content')
@php
    $fields = \App\Models\ContactRole::FIELDS;
    $selectedRole = (int) old('contact_role_id', $contact->contact_role_id);
@endphp
<div class="page-head"><div>
    <h2>{{ $contact->exists ? 'Edit '.$contact->fullName() : ($plant ? 'Add a plant contact' : 'Add a site-wide contact') }}</h2>
    <p>{{ $customer->company_name }} · {{ $site->name }}{{ $plant ? ' · '.$plant->name : ' (whole site)' }}</p>
</div></div>
<form method="post" action="{{ $contact->exists ? route('clients.contacts.update', [$customer, $contact]) : route('clients.contacts.store', [$customer, $site]) }}" id="contact-form">
    @csrf @if($contact->exists) @method('PUT') @endif
    @if($plant && ! $contact->exists)<input type="hidden" name="plant" value="{{ $plant->id }}">@endif
    <div class="card" style="max-width:880px">
        <div class="form-row">
            <label for="contact_role_id">1. Their role</label>
            <select id="contact_role_id" name="contact_role_id" required>
                <option value="">Choose the role first…</option>
                @foreach($roles as $role)
                    <option value="{{ $role->id }}" data-required="{{ implode(',', $role->required_fields ?? []) }}" data-contact="{{ $role->needs_contact_method ? 1 : 0 }}" @selected($selectedRole === $role->id)>{{ $role->name }}</option>
                @endforeach
            </select>
            <small class="muted" id="role-hint">The role decides which details are required.</small>
        </div>

        <fieldset style="border:0;padding:0;margin:0">
            <legend class="muted small" style="margin-bottom:8px">2. Their details. Fields marked * are required for the chosen role.</legend>
            <div class="form-grid">
                <div class="form-row">
                    <label for="first_name">First name *</label>
                    <input id="first_name" type="text" name="first_name" value="{{ old('first_name', $contact->first_name) }}" required maxlength="120" autocomplete="off">
                </div>
                @foreach($fields as $field => $label)
                    <div class="form-row" data-field="{{ $field }}">
                        <label for="{{ $field }}">{{ $label }} <span class="req" hidden>*</span></label>
                        <input id="{{ $field }}" name="{{ $field }}" value="{{ old($field, $contact->{$field}) }}" autocomplete="off"
                               type="{{ $field === 'email' ? 'email' : (in_array($field, ['phone', 'mobile'], true) ? 'tel' : 'text') }}"
                               maxlength="{{ $field === 'email' ? 255 : 120 }}">
                    </div>
                @endforeach
            </div>
            <p class="muted small" id="contact-method-hint" style="margin-top:-6px">At least one of phone, mobile or email is needed.</p>
        </fieldset>

        <div class="form-row">
            <label for="notes">Notes (optional)</label>
            <textarea id="notes" name="notes" rows="2">{{ old('notes', $contact->notes) }}</textarea>
        </div>

        @if($contact->exists)
            <div class="form-row">
                <label for="status">Status</label>
                <select id="status" name="status" required>
                    <option value="active" @selected(old('status', $contact->status) === 'active')>Active</option>
                    <option value="left" @selected(old('status', $contact->status) === 'left')>Left the company</option>
                </select>
            </div>
        @else
            <p class="muted small">If someone's details change later, add them again as a new contact. A manager can mark the old one as having left.</p>
        @endif

        <div class="actions">
            <button class="btn primary" type="submit">{{ $contact->exists ? 'Save contact' : 'Add contact' }}</button>
            <a class="btn" href="{{ route('clients.show', $customer) }}#site-{{ $site->id }}">Cancel</a>
        </div>
    </div>
</form>
<script>
// Marks the fields the chosen role requires. The server checks the same rules.
(function () {
    var select = document.getElementById('contact_role_id');
    var hint = document.getElementById('contact-method-hint');
    function apply() {
        var option = select.options[select.selectedIndex];
        var required = option && option.dataset.required ? option.dataset.required.split(',') : [];
        document.querySelectorAll('[data-field]').forEach(function (row) {
            var on = required.indexOf(row.dataset.field) !== -1;
            row.querySelector('.req').hidden = !on;
            row.querySelector('input').required = on;
        });
        hint.hidden = !(option && option.dataset.contact === '1');
    }
    select.addEventListener('change', apply);
    apply();
})();
</script>
@endsection
