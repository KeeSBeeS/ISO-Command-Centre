<?php

namespace App\Models;

use App\Models\Concerns\RecordsClientChanges;
use App\Oil\LimitSet;
use App\Oil\OilEvaluator;
use App\Oil\Parameters;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * One oil reading on a sample point: draft → review → approved.
 * Values are judged in code (OilEvaluator) every time they are saved.
 */
class OilSample extends Model
{
    use RecordsClientChanges;
    use SoftDeletes;

    public const STATUSES = ['draft' => 'Draft', 'review' => 'Waiting for review', 'approved' => 'Approved'];

    public const SEVERITIES = ['normal' => 'Normal', 'monitor' => 'Monitor', 'caution' => 'Caution', 'critical' => 'Critical'];

    protected $fillable = [
        'oil_sample_point_id', 'sample_date', 'lab_name', 'lab_sample_no', 'machine_hours', 'oil_hours', 'oil_changed',
        'iso_code', 'source', 'status', 'application', 'severity', 'severity_reason', 'data_gaps', 'interpretation',
        'recommendations', 'report_no', 'report_path', 'approved_by', 'approved_at', 'created_by',
    ];

    protected $casts = [
        'sample_date' => 'date',
        'oil_changed' => 'boolean',
        'machine_hours' => 'float',
        'oil_hours' => 'float',
        'data_gaps' => 'array',
        'approved_at' => 'datetime',
    ];

    public function point()
    {
        return $this->belongsTo(OilSamplePoint::class, 'oil_sample_point_id')->withTrashed();
    }

    public function values()
    {
        return $this->hasMany(OilSampleValue::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** parameter => value (null = not tested) */
    public function valueMap(): array
    {
        return $this->values->pluck('value', 'parameter')->all();
    }

    /**
     * Stores the measured values and judges them against the limits that apply.
     * Values left empty are not stored at all, so they can never read as 0.
     *
     * @param  array<string, mixed>  $values  parameter => value
     */
    public function saveValues(array $values): void
    {
        $point = $this->point;
        $application = $point->application ?: 'other';
        $measured = array_filter(
            array_intersect_key($values, array_flip(Parameters::all())),
            fn ($v) => $v !== null && $v !== ''
        );

        $evaluation = (new OilEvaluator)->evaluate(
            array_map('floatval', $measured),
            LimitSet::for($application, $point->customerId()),
            $application,
            $point->references(),
        );

        DB::transaction(function () use ($measured, $evaluation, $application) {
            $this->values()->delete();
            foreach ($measured as $parameter => $value) {
                $row = $evaluation->rows[$parameter];
                $this->values()->create([
                    'parameter' => $parameter,
                    'category' => Parameters::category($parameter),
                    'value' => (float) $value,
                    'unit' => $row['unit'],
                    'status' => $row['status'],
                    'caution_at' => $row['caution_at'],
                    'critical_at' => $row['critical_at'],
                    'limit_source' => $row['limit_source'],
                ]);
            }
            $this->forceFill([
                'application' => $application,
                'severity' => $evaluation->severity,
                'severity_reason' => $evaluation->reason,
                'data_gaps' => $evaluation->dataGaps,
            ])->save();
        });

        $this->unsetRelation('values');
    }

    /** Re-judges the stored values, e.g. after the limits or the sample point changed. */
    public function reevaluate(): void
    {
        $this->saveValues($this->values()->pluck('value', 'parameter')->all());
    }

    /** The reading before this one on the same sample point, for comparison. */
    public function previous(): ?self
    {
        return static::where('oil_sample_point_id', $this->oil_sample_point_id)
            ->where('id', '!=', $this->id)
            ->where(fn ($q) => $q->where('sample_date', '<', $this->sample_date)
                ->orWhere(fn ($q2) => $q2->where('sample_date', $this->sample_date)->where('id', '<', $this->id)))
            ->orderByDesc('sample_date')->orderByDesc('id')
            ->with('values')
            ->first();
    }

    public function isEditable(): bool
    {
        return $this->status !== 'approved';
    }

    public function changeSubjectType(): string
    {
        return 'oil_sample';
    }

    public function changeSubjectLabel(): string
    {
        return 'Oil reading of '.optional($this->sample_date)->format('d M Y').($this->point ? ' on '.$this->point->name : '');
    }

    public function changeCustomerId(): ?int
    {
        return $this->point?->customerId();
    }
}
