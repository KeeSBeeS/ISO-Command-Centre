<?php

namespace App\Models;

use App\Models\Concerns\RecordsClientChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** An oil compartment on an asset, such as Mill A's main gearbox. Readings are taken here. */
class OilSamplePoint extends Model
{
    use RecordsClientChanges;
    use SoftDeletes;

    protected $fillable = [
        'client_asset_id', 'name', 'application', 'oil_brand', 'oil_product', 'iso_vg', 'reference_visc40',
        'reference_visc100', 'capacity_l', 'notes', 'is_active', 'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'iso_vg' => 'integer',
        'reference_visc40' => 'float',
        'reference_visc100' => 'float',
        'capacity_l' => 'float',
    ];

    public function asset()
    {
        return $this->belongsTo(ClientAsset::class, 'client_asset_id')->withTrashed();
    }

    public function samples()
    {
        return $this->hasMany(OilSample::class)->orderByDesc('sample_date')->orderByDesc('id');
    }

    public function latestSample()
    {
        return $this->hasOne(OilSample::class)->ofMany(['sample_date' => 'max', 'id' => 'max']);
    }

    /** New-oil values for band limits: viscosity at 40 °C falls back to the ISO VG grade. */
    public function references(): array
    {
        return [
            'visc40' => $this->reference_visc40 ?: ($this->iso_vg ?: null),
            'visc100' => $this->reference_visc100 ?: null,
        ];
    }

    /** "Shell Omala S2 GX 320 (ISO VG 320)" */
    public function oilLabel(): string
    {
        $oil = collect([$this->oil_brand, $this->oil_product])->filter()->implode(' ');

        return trim($oil.($this->iso_vg ? ' (ISO VG '.$this->iso_vg.')' : '')) ?: 'Oil not recorded';
    }

    public function customerId(): ?int
    {
        return $this->asset?->changeCustomerId();
    }

    public function changeSubjectType(): string
    {
        return 'sample_point';
    }

    public function changeSubjectLabel(): string
    {
        return $this->name.($this->asset ? ' on '.$this->asset->name : '');
    }

    public function changeCustomerId(): ?int
    {
        return $this->customerId();
    }
}
