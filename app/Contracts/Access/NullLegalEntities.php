<?php

namespace App\Contracts\Access;

final class NullLegalEntities implements LegalEntities
{
    public function forOrganization(int $organizationId): array
    {
        return [];
    }

    public function primary(int $organizationId): ?LegalEntitySummary
    {
        return null;
    }

    public function find(int $organizationId, int $id): ?LegalEntitySummary
    {
        return null;
    }

    public function lock(int $organizationId, ?int $id): ?LegalEntitySummary
    {
        return null;
    }
}
