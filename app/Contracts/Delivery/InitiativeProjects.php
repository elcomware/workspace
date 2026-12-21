<?php

namespace App\Contracts\Delivery;

use Illuminate\Container\Attributes\Bind;

/**
 * Delivery project health and progress exposed for strategic initiatives.
 * Implemented by the Delivery module; defaults to NullInitiativeProjects.
 */
#[Bind(NullInitiativeProjects::class)]
interface InitiativeProjects
{
    /**
     * All projects in the organisation with their health and progress snapshot.
     *
     * @return list<InitiativeProjectHealth>
     */
    public function allForOrganization(int $organizationId): array;

    /**
     * Health snapshots keyed by project id for the requested ids.
     *
     * @param  list<int>  $projectIds
     * @return array<int, InitiativeProjectHealth>
     */
    public function byIds(int $organizationId, array $projectIds): array;
}
