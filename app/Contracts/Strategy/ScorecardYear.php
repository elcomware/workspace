<?php

namespace App\Contracts\Strategy;

/**
 * A year's strategy scorecard: progress per area and the state of
 * stakeholder commitments.
 */
final readonly class ScorecardYear
{
    /**
     * @param  list<ScorecardArea>  $areas  Always People, Process, Purpose in that order.
     */
    public function __construct(
        public int $year,
        public ?string $planName,
        public array $areas,
        public int $commitmentsMet = 0,
        public int $commitmentsShortfall = 0,
        public int $commitmentsUnreported = 0,
    ) {}
}
