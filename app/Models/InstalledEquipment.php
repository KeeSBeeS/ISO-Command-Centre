<?php

namespace App\Models;

use App\Models\Concerns\RecordsClientChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/** Equipment we fit or service on a client asset: a filter, breather, lubricator, ... */
class InstalledEquipment extends Model
{
    use RecordsClientChanges;
    use SoftDeletes;

    protected $table = 'installed_equipment';

    public const STATUSES = ['active' => 'Active', 'removed' => 'Removed', 'replaced' => 'Replaced'];

    /** Days before the due date that "due soon" shows. */
    public const DUE_SOON_DAYS = 14;

    protected $fillable = [
        'client_asset_id', 'equipment_type_id', 'position', 'manufacturer', 'model', 'serial_numbers', 'quantity',
        'installed_on', 'installed_by', 'supplied_by_us', 'service_interval_days', 'last_service_on', 'next_service_due',
        'status', 'replaced_by_id', 'details', 'notes', 'created_by',
    ];

    protected $casts = [
        'installed_on' => 'date',
        'last_service_on' => 'date',
        'next_service_due' => 'date',
        'supplied_by_us' => 'boolean',
        'quantity' => 'integer',
        'service_interval_days' => 'integer',
        'details' => 'array',
    ];

    protected static function booted(): void
    {
        // Next due always follows the last service and the interval.
        static::saving(function (self $equipment) {
            $equipment->next_service_due = $equipment->service_interval_days && $equipment->last_service_on && $equipment->status === 'active'
                ? Carbon::parse($equipment->last_service_on)->addDays($equipment->service_interval_days)
                : null;
        });
    }

    public function asset()
    {
        return $this->belongsTo(ClientAsset::class, 'client_asset_id')->withTrashed();
    }

    public function type()
    {
        return $this->belongsTo(EquipmentType::class, 'equipment_type_id');
    }

    public function services()
    {
        return $this->hasMany(EquipmentService::class)->orderByDesc('serviced_on')->orderByDesc('id');
    }

    public function photos()
    {
        return $this->hasMany(ClientPhoto::class, 'photoable_id')->where('photoable_type', 'equipment')->latest('id');
    }

    public function replacedBy()
    {
        return $this->belongsTo(self::class, 'replaced_by_id');
    }

    public function replaces()
    {
        return $this->hasOne(self::class, 'replaced_by_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** "Filter – Gearbox drive end" */
    public function label(): string
    {
        return collect([$this->type?->name ?? 'Equipment', $this->position])->filter()->implode(' – ');
    }

    /** overdue, soon, ok or none */
    public function dueState(): string
    {
        if (! $this->next_service_due || $this->status !== 'active') {
            return 'none';
        }
        if ($this->next_service_due->isBefore(today())) {
            return 'overdue';
        }

        return $this->next_service_due->lte(today()->addDays(self::DUE_SOON_DAYS)) ? 'soon' : 'ok';
    }

    /** Sets last service from the newest service record, or keeps a typed-in date if there is none. */
    public function refreshLastService(): void
    {
        $latest = $this->services()->max('serviced_on');
        if ($latest) {
            $this->last_service_on = $latest;
        }
        $this->save();
    }

    public function changeSubjectType(): string
    {
        return 'equipment';
    }

    public function changeSubjectLabel(): string
    {
        return $this->label().($this->asset ? ' on '.$this->asset->name : '');
    }

    public function changeCustomerId(): ?int
    {
        return $this->asset?->changeCustomerId();
    }
}
