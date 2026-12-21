<?php

namespace App\Contracts\Strategy;

use Illuminate\Container\Attributes\Bind;

/**
 * Annual plan indicators that people's objectives can be linked to.
 * Implemented by the Strategy module.
 */
#[Bind(NullAnnualTargets::class)]
interface AnnualTargets
{
    /** @return list<AnnualTarget> */
    public function forOrganization(int $organizationId): array;

    public function find(int $organizationId, int $indicatorId): ?AnnualTarget;

    public function annualPlanExists(int $organizationId, int $annualPlanId): bool;
}
