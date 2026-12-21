<?php

namespace App\Contracts\Delivery;

final class NullInitiativeProjects implements InitiativeProjects
{
    public function allForOrganization(int $organizationId): array
    {
        return [];
    }

    public function byIds(int $organizationId, array $projectIds): array
    {
        return [];
    }
}
