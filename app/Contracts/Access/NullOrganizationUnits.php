<?php

namespace App\Contracts\Access;

final class NullOrganizationUnits implements OrganizationUnits
{
    public function forOrganization(int $organizationId): array
    {
        return [];
    }
}
