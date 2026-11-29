<?php

namespace App\Models;

use App\Oil\OilEvaluator;
use Illuminate\Database\Eloquent\Model;

/**
 * A caution and critical level for one parameter on one application.
 * With a client set, it overrides the default for that client only.
 */
class OilLimit extends Model
{
    public const DIRECTIONS = [
        'upper' => 'Too high is bad',
        'lower' => 'Too low is bad',
        'band' => 'Must stay near the new-oil value',
    ];

    protected $fillable = [
        'customer_id', 'application', 'parameter', 'category', 'unit', 'direction', 'caution_max', 'critical_max',
        'caution_min', 'critical_min', 'band_caution_pct', 'band_critical_pct', 'source', 'notes',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /** "≥ 60 caution, ≥ 100 critical" */
    public function describe(): string
    {
        $n = fn ($v) => OilEvaluator::number($v === null ? null : (float) $v);

        return match ($this->direction) {
            'upper' => '≥ '.$n($this->caution_max).' caution, ≥ '.$n($this->critical_max).' critical',
            'lower' => '≤ '.$n($this->caution_min).' caution, ≤ '.$n($this->critical_min).' critical',
            default => $this->band_caution_pct !== null
                ? '±'.$n($this->band_caution_pct).'% caution, ±'.$n($this->band_critical_pct).'% critical of new oil'
                : 'Between '.$n($this->caution_min).' and '.$n($this->caution_max),
        };
    }
}
