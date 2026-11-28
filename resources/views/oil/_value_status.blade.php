{{-- One value's status. Needs $status. --}}
@switch($status)
    @case('critical')<span class="pill danger">Critical</span>@break
    @case('caution')<span class="pill warn">Caution</span>@break
    @case('ok')<span class="pill">OK</span>@break
    @case('no_limit')<span class="muted small">No limit</span>@break
    @default<span class="muted small">Not tested</span>
@endswitch
