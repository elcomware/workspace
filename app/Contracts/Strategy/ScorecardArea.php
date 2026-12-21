<?php

namespace App\Contracts\Strategy;

/**
 * One strategic area (People, Process or Purpose) for a year.
 */
final readonly class ScorecardArea
{
    public function __construct(
        /** "People", "Process" or "Purpose". */
        public string $name,
        /** Indicators that have a measurement in the year. */
        public int $reported,
        /** All indicators of the area in the year's plans. */
        public int $total,
        /** Average progress (0–100, each indicator capped at 100) of reported indicators; null when none reported. */
        public ?int $progress,
        /** Stakeholder commitments on this area's indicators that were met. */
        public int $commitmentsMet,
        /** All stakeholder commitments on this area's indicators. */
        public int $commitmentsTotal,
    ) {}
}
