<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What an oil compartment is (gearbox, hydraulic, ...). Decides which limits apply. */
class OilApplication extends Model
{
    protected $fillable = ['code', 'label', 'sort_order', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort_order' => 'integer'];

    /** @return array<string, string> code => label */
    public static function options(bool $activeOnly = true): array
    {
        return static::query()->when($activeOnly, fn ($q) => $q->where('is_active', true))
            ->orderBy('sort_order')->orderBy('label')->pluck('label', 'code')->all();
    }

    public static function labelFor(?string $code): string
    {
        return static::where('code', $code)->value('label') ?? ucfirst(str_replace('_', ' ', (string) $code));
    }
}
