<?php

namespace App\Contracts\Delivery;

final class NullProjectPortfolio implements ProjectPortfolio
{
    public function projects(int $organizationId): array
    {
        return [];
    }

    public function taskStatusCounts(int $organizationId): array
    {
        return [];
    }
}
