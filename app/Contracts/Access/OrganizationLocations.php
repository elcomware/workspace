<?php

namespace App\Contracts\Access;

use Illuminate\Container\Attributes\Bind;

/**
 * The physical sites (offices, branches) of an organisation.
 * Implemented by the Access module.
 */
#[Bind(NullOrganizationLocations::class)]
interface OrganizationLocations
{
    /** @return list<LocationSummary> ordered by name */
    public function forOrganization(int $organizationId): array;
}
