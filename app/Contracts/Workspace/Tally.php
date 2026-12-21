<?php

namespace App\Contracts\Workspace;

/**
 * "n of total" figure used by dashboard boxes and reports,
 * e.g. 4 open leads of 6, 1 proposal awaiting decision of 2.
 */
final readonly class Tally
{
    public function __construct(public int $count = 0, public int $total = 0) {}

    /** Whole percentage of count over total, 0 when total is 0. */
    public function ratio(): int
    {
        return $this->total > 0 ? (int) round($this->count * 100 / $this->total) : 0;
    }
}
