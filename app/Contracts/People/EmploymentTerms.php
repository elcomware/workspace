<?php

namespace App\Contracts\People;

use Illuminate\Container\Attributes\Bind;

/**
 * Employment contracts (who is employed, in which role, on what base pay),
 * for payroll. Implemented by the People module.
 */
#[Bind(NullEmploymentTerms::class)]
interface EmploymentTerms
{
    /** @return list<EmploymentTerm> All contracts, sorted by employee name. */
    public function forOrganization(int $organizationId): array;

    public function find(int $organizationId, int $contractId): ?EmploymentTerm;
}
