<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A kind of client machine (mill, crusher, ...). Kept by management in Asset settings. */
class AssetType extends Model
{
    protected $fillable = ['name', 'slug', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    public function assets()
    {
        return $this->hasMany(ClientAsset::class);
    }
}
