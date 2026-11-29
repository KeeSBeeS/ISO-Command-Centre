<?php

namespace App\Oil;

use App\Models\OilLimit;
use App\Models\OilSample;
use App\Models\OilSamplePoint;
use Illuminate\Support\Collection;

/**
 * Trends per sample point and the change since the previous reading. Pure
 * arithmetic on stored values, so a trend can always be checked by hand.
 * Whether a change is better or worse follows the limit's direction.
 */
final class TrendService
{
    /** Changes smaller than this (5%) are lab noise, not a trend. */
    public const NOISE_PCT = 5.0;

    /** Readings of a sample point, oldest first, with their values. */
    public function readings(OilSamplePoint $point): Collection
    {
        return OilSample::where('oil_sample_point_id', $point->id)->with('values')
            ->orderBy('sample_date')->orderBy('id')->get();
    }

    /**
     * One series per parameter that has at least one measured value.
     *
     * @return array<string, array{label: string, unit: ?string, points: list<array{date: string, value: float, status: string, sample_id: int}>, caution: ?float, critical: ?float, direction: string}>
     */
    public function series(OilSamplePoint $point, ?Collection $readings = null): array
    {
        $readings ??= $this->readings($point);
        $limits = LimitSet::for($point->application ?: 'other', $point->customerId());
        $series = [];

        foreach ($readings as $reading) {
            foreach ($reading->values as $value) {
                if ($value->value === null) {
                    continue;
                }
                $limit = $limits->get($value->parameter);
                $series[$value->parameter] ??= [
                    'label' => Parameters::label($value->parameter),
                    'unit' => $value->unit,
                    'points' => [],
                    'caution' => $this->level($limit, 'caution', $point),
                    'critical' => $this->level($limit, 'critical', $point),
                    'bands' => $this->bands($limit, $point->references()[$value->parameter] ?? null),
                    'direction' => $limit?->direction ?? 'upper',
                    'category' => Parameters::category($value->parameter),
                ];
                $series[$value->parameter]['points'][] = [
                    'date' => $reading->sample_date->format('Y-m-d'),
                    'value' => (float) $value->value,
                    'status' => $value->status,
                    'sample_id' => $reading->id,
                ];
            }
        }

        // Parameters with limits and several readings first, in the usual category order.
        $order = array_flip(array_keys(Parameters::CATEGORY_LABELS));
        uasort($series, fn ($a, $b) => [($a['critical'] ?? $a['caution']) === null, $order[$a['category']] ?? 9, -count($a['points'])]
            <=> [($b['critical'] ?? $b['caution']) === null, $order[$b['category']] ?? 9, -count($b['points'])]);

        return $series;
    }

    /**
     * How each value moved since the previous reading.
     *
     * @return array<string, array{previous: float, change: float, pct: ?float, trend: string}> trend: worse, better, changed (no direction) or steady
     */
    public function compare(OilSample $current, ?OilSample $previous): array
    {
        if (! $previous) {
            return [];
        }

        $before = $previous->values->pluck('value', 'parameter');
        $limits = LimitSet::for($current->application ?: 'other', $current->point?->customerId());
        $out = [];

        foreach ($current->values as $value) {
            $old = $before[$value->parameter] ?? null;
            if ($value->value === null || $old === null) {
                continue;
            }
            $change = (float) $value->value - (float) $old;
            $pct = (float) $old != 0.0 ? abs($change) / abs((float) $old) * 100 : null;
            // Without a limit there is no "better" or "worse" direction.
            $direction = $limits->get($value->parameter)?->direction ?? 'none';

            $trend = 'steady';
            if (($pct === null && $change != 0.0) || ($pct !== null && $pct >= self::NOISE_PCT)) {
                $trend = match ($direction) {
                    'lower' => $change < 0 ? 'worse' : 'better',
                    'upper' => $change > 0 ? 'worse' : 'better',
                    default => 'changed',
                };
            }
            $out[$value->parameter] = ['previous' => (float) $old, 'change' => $change, 'pct' => $pct, 'trend' => $trend];
        }

        return $out;
    }

    /**
     * Band limits around the new-oil value, as lines to draw: [[value, 'caution'|'critical'], ...].
     *
     * @return list<array{0: float, 1: string}>
     */
    private function bands(?OilLimit $limit, ?float $reference): array
    {
        if (! $limit || $limit->direction !== 'band') {
            return [];
        }
        if ($reference && $limit->band_caution_pct !== null) {
            $lines = [];
            foreach (['caution' => $limit->band_caution_pct, 'critical' => $limit->band_critical_pct] as $kind => $pct) {
                if ($pct !== null) {
                    $lines[] = [$reference * (1 - $pct / 100), $kind];
                    $lines[] = [$reference * (1 + $pct / 100), $kind];
                }
            }

            return $lines;
        }

        return array_values(array_filter([
            $limit->caution_min !== null ? [(float) $limit->caution_min, 'caution'] : null,
            $limit->caution_max !== null ? [(float) $limit->caution_max, 'caution'] : null,
            $limit->critical_min !== null ? [(float) $limit->critical_min, 'critical'] : null,
            $limit->critical_max !== null ? [(float) $limit->critical_max, 'critical'] : null,
        ]));
    }

    private function level(?OilLimit $limit, string $which, OilSamplePoint $point): ?float
    {
        if (! $limit) {
            return null;
        }

        $value = match ($limit->direction) {
            'upper' => $which === 'caution' ? $limit->caution_max : $limit->critical_max,
            'lower' => $which === 'caution' ? $limit->caution_min : $limit->critical_min,
            default => null,
        };

        return $value === null ? null : (float) $value;
    }
}
