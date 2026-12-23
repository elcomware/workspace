<?php

namespace App\Contracts\Access;

use Illuminate\Container\Attributes\Bind;

/**
 * The business units (departments, teams of teams) of an organisation.
 * Implemented by the Access module.
 */
#[Bind(NullOrganizationUnits::class)]
interface OrganizationUnits
{
    /** @return list<UnitSummary> ordered by name */
    public function forOrganization(int $organizationId): array;

    /**
     * @param  list<int>  $ids
     * @return array<int,string>
     */
    public function namesForIds(int $organizationId, array $ids): array;
}
