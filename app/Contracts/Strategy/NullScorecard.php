<?php

namespace App\Contracts\Strategy;

final class NullScorecard implements Scorecard
{
    public function year(int $organizationId, int $year): ScorecardYear
    {
        return new ScorecardYear($year, null, array_map(
            fn (string $area) => new ScorecardArea($area, 0, 0, null, 0, 0),
            ['People', 'Process', 'Purpose'],
        ));
    }
}
