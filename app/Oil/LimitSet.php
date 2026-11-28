<?php

namespace App\Oil;

use App\Models\OilLimit;

/**
 * The limits that apply to one reading: the defaults for the application,
 * with any override set for that client taking their place.
 */
final class LimitSet
{
    /** @param array<string, OilLimit> $limits parameter => limit */
    private function __construct(private readonly array $limits) {}

    public static function for(string $application, ?int $customerId): self
    {
        $rows = OilLimit::where('application', $application)
            ->where(fn ($q) => $q->whereNull('customer_id')->when($customerId, fn ($q2) => $q2->orWhere('customer_id', $customerId)))
            ->get();

        $limits = [];
        // Defaults first, then client overrides replace them.
        foreach ($rows->sortBy(fn (OilLimit $l) => $l->customer_id === null ? 0 : 1) as $limit) {
            $limits[$limit->parameter] = $limit;
        }

        return new self($limits);
    }

    /** @param array<string, OilLimit> $limits */
    public static function fromArray(array $limits): self
    {
        return new self($limits);
    }

    public function get(string $parameter): ?OilLimit
    {
        return $this->limits[$parameter] ?? null;
    }

    public function isEmpty(): bool
    {
        return $this->limits === [];
    }
}
