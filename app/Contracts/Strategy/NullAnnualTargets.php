<?php

namespace App\Contracts\Strategy;

final class NullAnnualTargets implements AnnualTargets
{
    public function forOrganization(int $organizationId): array
    {
        return [];
    }

    public function find(int $organizationId, int $indicatorId): ?AnnualTarget
    {
        return null;
    }

    public function annualPlanExists(int $organizationId, int $annualPlanId): bool
    {
        return false;
    }
}
