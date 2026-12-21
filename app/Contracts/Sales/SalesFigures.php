<?php

namespace App\Contracts\Sales;

use App\Contracts\Workspace\Tally;
use Illuminate\Container\Attributes\Bind;

/**
 * Pipeline distribution and agreed contract values, for billing and reports.
 * Implemented by the Sales module.
 */
#[Bind(NullSalesFigures::class)]
interface SalesFigures
{
    /**
     * Opportunities per pipeline stage, in stage order ("Discovery" => 2…).
     *
     * @return array<string, int>
     */
    public function stageCounts(int $organizationId): array;

    /** Opportunities won, of all opportunities. */
    public function wonOpportunities(int $organizationId): Tally;

    /**
     * Total of accepted proposals (tax included) per client account id.
     *
     * @return array<int, float>
     */
    public function acceptedValueByAccount(int $organizationId): array;
}
