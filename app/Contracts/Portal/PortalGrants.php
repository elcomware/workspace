<?php

namespace App\Contracts\Portal;

use Illuminate\Container\Attributes\Bind;

/**
 * Client portal access grants, for modules that act on a client's behalf.
 * Implemented by the Portal module.
 */
#[Bind(NullPortalGrants::class)]
interface PortalGrants
{
    /** True when the grant exists in the organisation for that project. */
    public function grantsProject(int $organizationId, int $projectId, int $accessId): bool;

    /** @return array<int, list<string>> client user names with an active grant, keyed by project id */
    public function activeClients(int $organizationId): array;
}
