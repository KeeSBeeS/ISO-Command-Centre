<?php

namespace App\Oil;

use App\Models\OilLimit;

/**
 * Judges measured values against limits, in code, never by AI: two identical
 * readings always get the same rating, and every flag points at a limit row.
 * The rules are the oil platform's (AnalysisService::evaluate/statusFor/escalate),
 * plus band limits measured against the sample point's new-oil viscosity.
 *
 * A value that was not tested is null, never 0, and is never rated healthy.
 */
final class OilEvaluator
{
    private const RANK = ['normal' => 0, 'monitor' => 1, 'caution' => 2, 'critical' => 3];

    /**
     * @param  array<string, float|int|string|null>  $values  parameter => value (null = not tested)
     * @param  array<string, float|null>  $references  new-oil values for band limits, e.g. ['visc40' => 220]
     */
    public function evaluate(array $values, LimitSet $limits, string $application, array $references = []): Evaluation
    {
        $rows = [];
        $gaps = [];
        $notTested = [];
        $severity = 'normal';
        $measured = 0;

        foreach ($values as $parameter => $value) {
            $limit = $limits->get($parameter);
            if ($value === null || $value === '' || ! is_numeric($value)) {
                $rows[$parameter] = ['status' => 'not_tested', 'caution_at' => null, 'critical_at' => null, 'limit_source' => null, 'unit' => $limit?->unit ?? Parameters::unit($parameter)];
                $notTested[] = Parameters::label($parameter);

                continue;
            }

            $measured++;
            $value = (float) $value;
            [$status, $cautionAt, $criticalAt, $note] = $limit ? $this->statusFor($value, $limit, $references[$parameter] ?? null) : ['no_limit', null, null, null];
            if ($status === 'no_limit' && $limit !== null) {
                $gaps[] = Parameters::label($parameter).' can\'t be judged: set the oil\'s ISO VG grade or new-oil viscosity on the sample point.';
            } elseif ($status === 'no_limit' && Parameters::category($parameter) !== 'additive') {
                $gaps[] = 'No limit is set for '.Parameters::label($parameter).' on this application.';
            }

            $rows[$parameter] = [
                'status' => $status,
                'caution_at' => $cautionAt,
                'critical_at' => $criticalAt,
                'limit_source' => collect([$limit?->source, $note])->filter()->implode(' · ') ?: null,
                'unit' => $limit?->unit ?? Parameters::unit($parameter),
            ];
            $severity = $this->escalate($severity, $status);
        }

        if ($application === 'other') {
            $gaps[] = 'The sample point\'s application is "Other", so few limits apply. Set the right application for accurate limits.';
        } elseif ($limits->isEmpty()) {
            $gaps[] = 'No limits are set for this application yet. Add them under Oil settings.';
        }
        if ($notTested !== []) {
            $gaps[] = 'Not tested: '.implode(', ', array_slice($notTested, 0, 25)).(count($notTested) > 25 ? ', and others' : '')
                .'. These are left out of the rating; they are not zero.';
        }

        // Nothing measured is not a clean result: it needs a look.
        $insufficient = $measured === 0;
        if ($insufficient) {
            $severity = 'monitor';
        }

        return new Evaluation($rows, $severity, $this->reason($severity, $rows, $values, $insufficient), array_values(array_unique($gaps)));
    }

    /** @return array{0: string, 1: ?float, 2: ?float, 3: ?string} status, caution level, critical level, note */
    private function statusFor(float $value, OilLimit $limit, ?float $reference): array
    {
        $num = fn ($v) => $v === null ? null : (float) $v;
        $cMax = $num($limit->caution_max);
        $crMax = $num($limit->critical_max);
        $cMin = $num($limit->caution_min);
        $crMin = $num($limit->critical_min);

        if ($limit->direction === 'upper') {
            $status = $crMax !== null && $value >= $crMax ? 'critical' : ($cMax !== null && $value >= $cMax ? 'caution' : 'ok');

            return [$status, $cMax, $crMax, null];
        }

        if ($limit->direction === 'lower') {
            $status = $crMin !== null && $value <= $crMin ? 'critical' : ($cMin !== null && $value <= $cMin ? 'caution' : 'ok');

            return [$status, $cMin, $crMin, null];
        }

        // Band: explicit bounds when set, otherwise a % either side of the new-oil value.
        if ($cMin === null && $cMax === null && $crMin === null && $crMax === null) {
            if (! $reference || $limit->band_caution_pct === null) {
                return ['no_limit', null, null, 'Needs the new-oil value on the sample point'];
            }
            $off = abs($value - $reference) / $reference * 100;
            $status = $limit->band_critical_pct !== null && $off >= (float) $limit->band_critical_pct ? 'critical'
                : ($off >= (float) $limit->band_caution_pct ? 'caution' : 'ok');
            $note = sprintf('±%s%% caution%s of %s %s new oil', self::number((float) $limit->band_caution_pct),
                $limit->band_critical_pct !== null ? ', ±'.self::number((float) $limit->band_critical_pct).'% critical' : '',
                self::number($reference), $limit->unit ?? '');

            return [$status, null, null, $note];
        }

        $status = ($crMin !== null && $value <= $crMin) || ($crMax !== null && $value >= $crMax) ? 'critical'
            : (($cMin !== null && $value <= $cMin) || ($cMax !== null && $value >= $cMax) ? 'caution' : 'ok');

        return [$status, $cMax ?? $cMin, $crMax ?? $crMin, null];
    }

    private function escalate(string $current, string $status): string
    {
        $candidate = ['caution' => 'caution', 'critical' => 'critical'][$status] ?? 'normal';

        return self::RANK[$candidate] > self::RANK[$current] ? $candidate : $current;
    }

    private function reason(string $severity, array $rows, array $values, bool $insufficient): string
    {
        if ($insufficient) {
            return 'No measured results were entered, so the oil\'s condition could not be assessed. This is not a clean result.';
        }

        $flagged = [];
        foreach ($rows as $parameter => $row) {
            if (in_array($row['status'], ['caution', 'critical'], true)) {
                $flagged[] = sprintf('%s %s %s (%s)', Parameters::label($parameter), self::number((float) $values[$parameter]), $row['unit'] ?? '', $row['status']);
            }
        }

        if ($flagged === []) {
            return 'All measured values are within the limits for this application. This covers only what the laboratory tested.';
        }

        return sprintf('%s: %d value(s) outside the limits: %s.', ucfirst($severity), count($flagged), implode('; ', array_slice($flagged, 0, 8)));
    }

    public static function number(?float $value): string
    {
        if ($value === null) {
            return '—';
        }

        return rtrim(rtrim(number_format($value, 4, '.', ' '), '0'), '.');
    }
}
