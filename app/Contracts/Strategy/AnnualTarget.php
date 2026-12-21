<?php

namespace App\Contracts\Strategy;

/**
 * One indicator of a unit's annual plan, with its target and latest result.
 */
final readonly class AnnualTarget
{
    public function __construct(
        public int $indicatorId,
        public int $year,
        public string $unit,
        public string $objective,
        public string $plan,
        public string $measure,
        public float $target,
        public string $symbol,
        /** Latest recorded measurement in the year, or null when none. */
        public ?float $actual,
    ) {}
}
