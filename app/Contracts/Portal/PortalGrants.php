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
    /** True only when this module confirms no retained client-facing history for the project. */
    public function confirmsNoProjectClientHistory(int $organizationId, int $projectId): bool;

    /** True when the grant exists in the organisation for that project. */
    public function grantsProject(int $organizationId, int $projectId, int $accessId): bool;

    /** @return array<int, list<string>> client user names with an active grant, keyed by project id */
    public function activeClients(int $organizationId): array;
}
