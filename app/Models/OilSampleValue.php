<?php

namespace App\Models;

use App\Oil\Parameters;
use Illuminate\Database\Eloquent\Model;

/** One measured value of a reading. A null value means "not tested", never 0. */
class OilSampleValue extends Model
{
    public $timestamps = false;

    protected $fillable = ['oil_sample_id', 'parameter', 'category', 'value', 'unit', 'status', 'caution_at', 'critical_at', 'limit_source'];

    protected $casts = ['value' => 'float', 'caution_at' => 'float', 'critical_at' => 'float'];

    public function label(): string
    {
        return Parameters::label($this->parameter);
    }
}
