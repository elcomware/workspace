<?php

namespace App\Contracts\Access;

final class NullOrganizationLocations implements OrganizationLocations
{
    public function forOrganization(int $organizationId): array
    {
        return [];
    }
}
