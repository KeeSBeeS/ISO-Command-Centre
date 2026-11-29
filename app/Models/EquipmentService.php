<?php

namespace App\Models;

use App\Models\Concerns\RecordsClientChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One service visit to an installed equipment item. */
class EquipmentService extends Model
{
    use RecordsClientChanges;
    use SoftDeletes;

    public const ACTIONS = [
        'inspection' => 'Inspection',
        'element_replaced' => 'Element / cartridge replaced',
        'top_up' => 'Top-up',
        'repair' => 'Repair',
        'removed' => 'Removed',
        'other' => 'Other',
    ];

    protected $fillable = ['installed_equipment_id', 'serviced_on', 'action', 'performed_by', 'notes', 'created_by'];

    protected $casts = ['serviced_on' => 'date'];

    public function equipment()
    {
        return $this->belongsTo(InstalledEquipment::class, 'installed_equipment_id')->withTrashed();
    }

    public function photos()
    {
        return $this->hasMany(ClientPhoto::class, 'photoable_id')->where('photoable_type', 'service')->latest('id');
    }

    public function actionLabel(): string
    {
        return self::ACTIONS[$this->action] ?? ucfirst((string) $this->action);
    }

    public function changeSubjectType(): string
    {
        return 'service';
    }

    public function changeSubjectLabel(): string
    {
        return $this->actionLabel().' of '.($this->equipment?->label() ?? 'equipment').' on '.optional($this->serviced_on)->format('d M Y');
    }

    public function changeCustomerId(): ?int
    {
        return $this->equipment?->changeCustomerId();
    }
}
