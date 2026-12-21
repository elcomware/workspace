<?php

namespace App\Contracts\Strategy;

use Illuminate\Container\Attributes\Bind;

/**
 * The strategy scorecard for one year: for each area (People, Process,
 * Purpose) how many indicators were reported and their average progress from
 * baseline (0%) to annual target (100%), plus stakeholder commitments met,
 * short or unreported. Used by the dashboard pulse and annual reports.
 * Implemented by the Strategy module.
 */
#[Bind(NullScorecard::class)]
interface Scorecard
{
    public function year(int $organizationId, int $year): ScorecardYear;
}
