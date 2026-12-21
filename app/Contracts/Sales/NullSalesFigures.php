<?php

namespace App\Contracts\Sales;

use App\Contracts\Workspace\Tally;

final class NullSalesFigures implements SalesFigures
{
    public function stageCounts(int $organizationId): array
    {
        return [];
    }

    public function wonOpportunities(int $organizationId): Tally
    {
        return new Tally;
    }

    public function acceptedValueByAccount(int $organizationId): array
    {
        return [];
    }
}
