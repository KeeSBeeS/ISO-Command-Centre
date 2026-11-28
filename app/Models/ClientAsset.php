<?php

namespace App\Models;

use App\Models\Concerns\RecordsClientChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A client's machine on a plant, such as Mill A. */
class ClientAsset extends Model
{
    use RecordsClientChanges;
    use SoftDeletes;

    public const STATUSES = [
        'in_service' => 'In service',
        'standby' => 'Standby',
        'out_of_service' => 'Out of service',
        'decommissioned' => 'Decommissioned',
    ];

    public const CRITICALITY = ['A' => 'A – critical', 'B' => 'B – important', 'C' => 'C – standard'];

    protected $fillable = ['client_plant_id', 'asset_type_id', 'name', 'area', 'manufacturer', 'model', 'serial_number', 'criticality', 'status', 'notes', 'created_by'];

    public function plant()
    {
        return $this->belongsTo(ClientPlant::class, 'client_plant_id')->withTrashed();
    }

    public function type()
    {
        return $this->belongsTo(AssetType::class, 'asset_type_id');
    }

    public function equipment()
    {
        return $this->hasMany(InstalledEquipment::class);
    }

    public function samplePoints()
    {
        return $this->hasMany(OilSamplePoint::class)->orderBy('name');
    }

    public function photos()
    {
        return $this->hasMany(ClientPhoto::class, 'photoable_id')->where('photoable_type', 'asset')->latest('id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function changeSubjectType(): string
    {
        return 'asset';
    }

    public function changeSubjectLabel(): string
    {
        return $this->name;
    }

    public function changeCustomerId(): ?int
    {
        return $this->plant?->site?->customer_id;
    }
}
