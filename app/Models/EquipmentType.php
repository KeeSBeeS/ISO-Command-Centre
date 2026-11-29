<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A kind of installed equipment (filter, breather, ...) with its own extra fields. */
class EquipmentType extends Model
{
    protected $fillable = ['name', 'slug', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public function fields()
    {
        return $this->hasMany(EquipmentField::class)->orderBy('sort_order')->orderBy('id');
    }

    public function activeFields()
    {
        return $this->fields()->where('is_active', true);
    }

    public function equipment()
    {
        return $this->hasMany(InstalledEquipment::class);
    }
}
