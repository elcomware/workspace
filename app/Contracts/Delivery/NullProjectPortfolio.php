<?php

namespace App\Contracts\Delivery;

use Illuminate\Database\Query\Builder;

final class NullProjectPortfolio implements ProjectPortfolio
{
    public function signedCampaignProjectCounts(int $organizationId, Builder $signedContracts): ?array
    {
        return null;
    }

    public function projects(int $organizationId): array
    {
        return [];
    }

    public function taskStatusCounts(int $organizationId): array
    {
        return [];
    }
}
