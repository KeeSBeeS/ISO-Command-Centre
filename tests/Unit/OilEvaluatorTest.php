<?php

namespace Tests\Unit;

use App\Models\OilLimit;
use App\Oil\Evaluation;
use App\Oil\LimitSet;
use App\Oil\OilEvaluator;
use Tests\TestCase;

/** The rating rules, ported from the oil platform. Pure code: no database. */
class OilEvaluatorTest extends TestCase
{
    private function limits(): LimitSet
    {
        return LimitSet::fromArray([
            'Fe' => new OilLimit(['parameter' => 'Fe', 'direction' => 'upper', 'caution_max' => 100, 'critical_max' => 200, 'unit' => 'ppm', 'source' => 'Generic']),
            'tbn' => new OilLimit(['parameter' => 'tbn', 'direction' => 'lower', 'caution_min' => 4, 'critical_min' => 2.5, 'unit' => 'mgKOH/g']),
            'visc40' => new OilLimit(['parameter' => 'visc40', 'direction' => 'band', 'band_caution_pct' => 10, 'band_critical_pct' => 20, 'unit' => 'cSt', 'source' => 'ASTM D445']),
            'visc100' => new OilLimit(['parameter' => 'visc100', 'direction' => 'band', 'caution_min' => 12, 'caution_max' => 16, 'critical_min' => 10, 'critical_max' => 18, 'unit' => 'cSt']),
        ]);
    }

    private function evaluate(array $values, array $references = []): Evaluation
    {
        return (new OilEvaluator)->evaluate($values, $this->limits(), 'gearbox', $references);
    }

    public function test_upper_limits_flag_at_and_above_each_level(): void
    {
        $this->assertSame('ok', $this->evaluate(['Fe' => 99.9])->rows['Fe']['status']);
        $this->assertSame('caution', $this->evaluate(['Fe' => 100])->rows['Fe']['status']);
        $this->assertSame('critical', $this->evaluate(['Fe' => 200])->rows['Fe']['status']);
        $this->assertSame('critical', $this->evaluate(['Fe' => 250])->severity);
    }

    public function test_lower_limits_flag_at_and_below_each_level(): void
    {
        $this->assertSame('ok', $this->evaluate(['tbn' => 4.1])->rows['tbn']['status']);
        $this->assertSame('caution', $this->evaluate(['tbn' => 4])->rows['tbn']['status']);
        $this->assertSame('critical', $this->evaluate(['tbn' => 2.5])->rows['tbn']['status']);
    }

    public function test_band_limits_use_the_new_oil_value(): void
    {
        $refs = ['visc40' => 320.0];
        $this->assertSame('ok', $this->evaluate(['visc40' => 300], $refs)->rows['visc40']['status']);
        $this->assertSame('caution', $this->evaluate(['visc40' => 352], $refs)->rows['visc40']['status']);   // +10%
        $this->assertSame('critical', $this->evaluate(['visc40' => 250], $refs)->rows['visc40']['status']);  // -21.9%
        $this->assertStringContainsString('±10% caution, ±20% critical of 320 cSt new oil', $this->evaluate(['visc40' => 300], $refs)->rows['visc40']['limit_source']);

        // Without a new-oil value the viscosity can't be judged, and the gap says what to fix.
        $missing = $this->evaluate(['visc40' => 300]);
        $this->assertSame('no_limit', $missing->rows['visc40']['status']);
        $this->assertStringContainsString('ISO VG grade', implode(' ', $missing->dataGaps));
    }

    public function test_band_limits_with_explicit_bounds(): void
    {
        $this->assertSame('ok', $this->evaluate(['visc100' => 14])->rows['visc100']['status']);
        $this->assertSame('caution', $this->evaluate(['visc100' => 16.5])->rows['visc100']['status']);
        $this->assertSame('critical', $this->evaluate(['visc100' => 9])->rows['visc100']['status']);
    }

    public function test_not_tested_is_never_zero_and_never_healthy(): void
    {
        $result = $this->evaluate(['Fe' => null, 'tbn' => '']);
        $this->assertSame('not_tested', $result->rows['Fe']['status']);
        $this->assertSame('monitor', $result->severity, 'Nothing measured must not read as normal.');
        $this->assertStringContainsString('not a clean result', $result->reason);
        $this->assertStringContainsString('Not tested: Iron (Fe)', implode(' ', $result->dataGaps));

        // 0 is a real result.
        $this->assertSame('ok', $this->evaluate(['Fe' => 0])->rows['Fe']['status']);
        $this->assertSame('normal', $this->evaluate(['Fe' => 0])->severity);
    }

    public function test_the_worst_value_sets_the_severity_and_the_reason_names_it(): void
    {
        $result = $this->evaluate(['Fe' => 150, 'tbn' => 2]);
        $this->assertSame('critical', $result->severity);
        $this->assertStringContainsString('Iron (Fe) 150 ppm (caution)', $result->reason);
        $this->assertStringContainsString('Base number (TBN) 2 mgKOH/g (critical)', $result->reason);
    }

    public function test_values_without_a_limit_are_listed_but_not_rated(): void
    {
        $result = $this->evaluate(['Fe' => 10, 'Cu' => 500, 'Zn' => 900]);
        $this->assertSame('normal', $result->severity);
        $this->assertSame('no_limit', $result->rows['Cu']['status']);
        $this->assertStringContainsString('No limit is set for Copper (Cu)', implode(' ', $result->dataGaps));
        $this->assertStringNotContainsString('Zinc', implode(' ', $result->dataGaps), 'Additives without limits are normal and not a gap.');
    }
}
