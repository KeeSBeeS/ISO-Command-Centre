{{-- One contact line on the client summary page. --}}
<li class="client-contact {{ $contact->hasLeft() ? 'left' : '' }}">
    <div class="client-contact-top">
        <div class="client-contact-main">
            <strong>{{ $contact->fullName() }}</strong>
            <span class="pill {{ $contact->hasLeft() ? 'off' : 'info' }}">{{ $contact->role?->name ?? 'No role' }}</span>
            @if($contact->hasLeft())<span class="pill off">Left</span>@endif
            @if($contact->job_title)<span class="muted small">{{ $contact->job_title }}</span>@endif
        </div>
        @if($canEdit || $canDelete)
            <div class="client-contact-actions">
                @if($canEdit)<a class="btn client-icon-btn" href="{{ route('clients.contacts.edit', [$customer, $contact]) }}" aria-label="Edit {{ $contact->fullName() }}" title="Edit"><x-icon name="edit" size="18" /></a>@endif
                @if($canDelete)
                    <form method="post" action="{{ route('clients.contacts.destroy', [$customer, $contact]) }}" onsubmit="return confirm('Delete {{ addslashes($contact->fullName()) }}?')">@csrf @method('DELETE')
                        <button class="btn danger client-icon-btn" type="submit" aria-label="Delete {{ $contact->fullName() }}" title="Delete"><x-icon name="trash" size="18" /></button>
                    </form>
                @endif
            </div>
        @endif
    </div>
    <div class="client-contact-ways">
        @if($contact->phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact->phone) }}"><x-icon name="phone" size="16" /> {{ $contact->phone }}</a>@endif
        @if($contact->mobile)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact->mobile) }}"><x-icon name="phone" size="16" /> {{ $contact->mobile }} <span class="muted small">mobile</span></a>@endif
        @if($contact->email)<a href="mailto:{{ $contact->email }}"><x-icon name="mail" size="16" /> {{ $contact->email }}</a>@endif
    </div>
    @if($contact->notes)<div class="muted small">{{ $contact->notes }}</div>@endif
</li>
