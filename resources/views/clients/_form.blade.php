{{-- Client details. Kept short on purpose: head office is never contacted. --}}
<div class="card" style="max-width:880px">
    <div class="form-row">
        <label for="company_name">Company name</label>
        <input id="company_name" type="text" name="company_name" value="{{ old('company_name', $customer->company_name) }}" required maxlength="255" placeholder="e.g. DRD Gold" autocomplete="off">
        @if(! $customer->exists)
            <div id="similar-clients" class="alert warning" role="status" hidden style="margin-top:8px"></div>
        @endif
    </div>
    <div class="form-grid">
        <div class="form-row">
            <label for="location">Where they are</label>
            <input id="location" type="text" name="location" value="{{ old('location', $customer->location) }}" required maxlength="255" placeholder="e.g. Westonaria, Gauteng">
        </div>
        <div class="form-row">
            <label for="industry">What they do</label>
            <input id="industry" type="text" name="industry" value="{{ old('industry', $customer->industry) }}" required maxlength="255" placeholder="e.g. Gold mining, tailings retreatment">
        </div>
    </div>
    @if($customer->exists)
        <div class="form-row">
            <label for="status">Status</label>
            <select id="status" name="status" required>
                <option value="active" @selected(old('status', $customer->status) === 'active')>Active</option>
                <option value="inactive" @selected(old('status', $customer->status) === 'inactive')>Inactive</option>
            </select>
        </div>
    @endif
    <div class="form-row">
        <label for="notes">Notes (optional)</label>
        <textarea id="notes" name="notes" rows="3">{{ old('notes', $customer->notes) }}</textarea>
    </div>

    @if($customer->exists)
        <details @if($customer->hasEarlierDetails()) open @endif style="margin-bottom:16px">
            <summary><strong>Earlier details</strong> <span class="muted small">(captured before v3.3.0; new contacts go on sites and plants)</span></summary>
            <div class="form-grid" style="margin-top:12px">
                <div class="form-row"><label for="customer_code">Customer code</label><input id="customer_code" type="text" name="customer_code" value="{{ old('customer_code', $customer->customer_code) }}"></div>
                <div class="form-row"><label for="contact_person">Contact person</label><input id="contact_person" type="text" name="contact_person" value="{{ old('contact_person', $customer->contact_person) }}"></div>
                <div class="form-row"><label for="email">Email</label><input id="email" type="email" name="email" value="{{ old('email', $customer->email) }}"></div>
                <div class="form-row"><label for="phone">Phone</label><input id="phone" type="text" name="phone" value="{{ old('phone', $customer->phone) }}"></div>
            </div>
            <div class="form-row"><label for="address">Address</label><textarea id="address" name="address" rows="2">{{ old('address', $customer->address) }}</textarea></div>
        </details>
    @endif

    <div class="actions">
        <button class="btn primary" type="submit">{{ $customer->exists ? 'Save client' : 'Add client' }}</button>
        <a class="btn" href="{{ $customer->exists ? route('clients.show', $customer) : route('clients.index') }}">Cancel</a>
    </div>
</div>

@if(! $customer->exists)
<script>
// Shows existing clients with a similar name while typing, so nobody adds a
// duplicate. Clients the person cannot see are only counted, never named.
(function () {
    var input = document.getElementById('company_name');
    var box = document.getElementById('similar-clients');
    var timer = null;
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    input.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () {
            var name = input.value.trim();
            if (name.length < 3) { box.hidden = true; return; }
            fetch(@json(route('clients.similar')) + '?name=' + encodeURIComponent(name), { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (data) {
                    if (!data || (!data.own.length && !data.others)) { box.hidden = true; return; }
                    var html = '<strong>Check this is not a duplicate.</strong> ';
                    if (data.own.length) {
                        html += 'Similar clients: ' + data.own.map(function (c) { return '<a href="' + esc(c.url) + '">' + esc(c.name) + '</a>'; }).join(', ') + '. ';
                    }
                    if (data.others) {
                        html += data.others + ' similar client' + (data.others === 1 ? ' was' : 's were') + ' added by someone else. Ask your manager before adding it again.';
                    }
                    box.innerHTML = html;
                    box.hidden = false;
                })
                .catch(function () { box.hidden = true; });
        }, 300);
    });
})();
</script>
@endif
