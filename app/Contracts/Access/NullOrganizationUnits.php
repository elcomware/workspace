<?php

namespace App\Contracts\Access;

final class NullOrganizationUnits implements OrganizationUnits
{
    public function namesForIds(int $organizationId, array $ids): array
    {
        return [];
    }

    public function forOrganization(int $organizationId): array
    {
        return [];
    }
}
