<?php

namespace App\Oil;

/** The outcome of judging one reading: a row per value, the severity and why. */
final class Evaluation
{
    /**
     * @param  array<string, array{status: string, caution_at: ?float, critical_at: ?float, limit_source: ?string, unit: ?string}>  $rows
     * @param  list<string>  $dataGaps
     */
    public function __construct(
        public readonly array $rows,
        public readonly string $severity,
        public readonly string $reason,
        public readonly array $dataGaps,
    ) {}
}
