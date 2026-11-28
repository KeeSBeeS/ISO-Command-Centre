<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * An extra field of an equipment type, such as a filter's micron rating.
 * Values live in installed_equipment.details under the field's key, so
 * management can add fields without a code change.
 */
class EquipmentField extends Model
{
    public const TYPES = [
        'text' => 'Text',
        'number' => 'Number',
        'date' => 'Date',
        'select' => 'Choice list',
        'boolean' => 'Yes / no',
    ];

    protected $fillable = ['equipment_type_id', 'label', 'key', 'field_type', 'unit', 'options', 'is_required', 'sort_order', 'is_active'];

    protected $casts = [
        'options' => 'array',
        'is_required' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function type()
    {
        return $this->belongsTo(EquipmentType::class, 'equipment_type_id');
    }

    /** Validation rules for this field's value. */
    public function rules(): array
    {
        $rules = [$this->is_required && $this->field_type !== 'boolean' ? 'required' : 'nullable'];

        return array_merge($rules, match ($this->field_type) {
            'number' => ['numeric', 'between:-1000000000,1000000000'],
            'date' => ['date'],
            'select' => [Rule::in($this->options ?? [])],
            'boolean' => ['boolean'],
            default => ['string', 'max:255'],
        });
    }

    /** A stored value as people read it: "10 µm", "Yes", "12 Dec 2026". */
    public function display(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($this->field_type) {
            'boolean' => $value ? 'Yes' : 'No',
            'date' => rescue(fn () => Carbon::parse($value)->format('d M Y'), (string) $value, false),
            'number' => rtrim(rtrim(number_format((float) $value, 4, '.', ' '), '0'), '.').($this->unit ? ' '.$this->unit : ''),
            default => (string) $value,
        };
    }
}
