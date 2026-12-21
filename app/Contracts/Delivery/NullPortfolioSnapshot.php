<?php

namespace App\Contracts\Delivery;

use App\Contracts\Workspace\PriorityContext;

final class NullPortfolioSnapshot implements PortfolioSnapshot
{
    public function portfolio(int $organizationId): Portfolio
    {
        return new Portfolio;
    }

    public function priorities(PriorityContext $context): array
    {
        return [];
    }
}
