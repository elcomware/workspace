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

    /** Read the exact contract under its row lock in an active transaction. */
    public function lock(int $organizationId, int $contractId): ?EmploymentTerm;

    /** @return list<array{id:int, name:string, starts:string, ends:?string, currency:string, frequency:string}> Estimate setup selectors without pay amounts. */
    public function estimateChoices(int $organizationId): array;
}
