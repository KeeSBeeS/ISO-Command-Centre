{{-- Next service due, as a coloured pill. Needs $equipment. --}}
@switch($equipment->dueState())
    @case('overdue')<span class="pill danger">Overdue since {{ $equipment->next_service_due->format('d M Y') }}</span>@break
    @case('soon')<span class="pill warn">Due {{ $equipment->next_service_due->format('d M Y') }}</span>@break
    @case('ok')<span class="pill">Due {{ $equipment->next_service_due->format('d M Y') }}</span>@break
    @default<span class="muted">—</span>
@endswitch
