@php($uid = $field->exists ? 'f'.$field->id : 'new')
<form method="post" action="{{ $action }}">@csrf @if($method === 'PUT') @method('PUT') <input type="hidden" name="field_id" value="{{ $field->id }}"> @endif
    <div class="form-grid">
        <div class="form-row"><label for="{{ $uid }}-label">Label</label><input id="{{ $uid }}-label" type="text" name="label" value="{{ $field->label }}" required maxlength="120" placeholder="e.g. Micron rating"></div>
        <div class="form-row">
            <label for="{{ $uid }}-type">Kind</label>
            <select id="{{ $uid }}-type" name="field_type">@foreach(\App\Models\EquipmentField::TYPES as $value => $label)<option value="{{ $value }}" @selected($field->field_type === $value)>{{ $label }}</option>@endforeach</select>
        </div>
        <div class="form-row"><label for="{{ $uid }}-unit">Unit (numbers only)</label><input id="{{ $uid }}-unit" type="text" name="unit" value="{{ $field->unit }}" maxlength="20" placeholder="e.g. µm, L/min"></div>
        <div class="form-row"><label for="{{ $uid }}-order">Order</label><input id="{{ $uid }}-order" type="number" name="sort_order" value="{{ $field->sort_order }}" min="0" max="10000"></div>
    </div>
    <div class="form-row"><label for="{{ $uid }}-options">Choices (choice lists only, one per line)</label><textarea id="{{ $uid }}-options" name="options" rows="3">{{ implode("\n", $field->options ?? []) }}</textarea></div>
    <div class="actions">
        <label class="check"><input type="checkbox" name="is_required" value="1" @checked($field->is_required)><span>Required</span></label>
        @if($field->exists)<label class="check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($field->is_active)><span>In use</span></label>@endif
        <button class="btn primary" type="submit">{{ $button }}</button>
    </div>
</form>
