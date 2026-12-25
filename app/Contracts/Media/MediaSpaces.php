<?php

namespace App\Contracts\Media;

use Illuminate\Container\Attributes\Bind;

/**
 * Space (library) provisioning and discovery across modules.
 * Owning modules declare spaces through MediaSpaceProvider or call
 * ensureSpace() when a scoped record (such as a project) is created.
 * Implemented by the Media module.
 */
#[Bind(NullMediaSpaces::class)]
interface MediaSpaces
{
    /** Idempotently creates or updates the space and its default folders; returns library id. */
    public function ensureSpace(int $organizationId, int $ownerMemberId, MediaSpaceDefinition $definition, bool $requireNew = false): int;

    /**
     * Ensures every space declared by tagged MediaSpaceProvider implementations exists.
     *
     * @return list<MediaSpaceSummary>
     */
    public function syncOrganizationSpaces(int $organizationId, int $ownerMemberId): array;

    /** @return list<MediaSpaceSummary> */
    public function listForOrganization(int $organizationId): array;

    public function findForOrganization(int $organizationId, string $key): ?MediaSpaceSummary;

    public function documentSpace(int $organizationId, ?int $projectId): string;
}
