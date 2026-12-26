<?php

namespace App\Contracts\Delivery;

final class NullClientProjects implements ClientProjects
{
    public function projects(int $organizationId): array
    {
        return [];
    }

    /**
     * @param  list<int>  $projectIds
     * @return list<ClientProject>
     */
    public function sharedProjects(int $organizationId, array $projectIds): array
    {
        return [];
    }

    public function invitationChoices(int $organizationId, string $search): array
    {
        return [];
    }

    public function find(int $organizationId, int $projectId): ?ClientProject
    {
        return null;
    }

    public function sharedVersions(int $organizationId, int $projectId): array
    {
        return [];
    }

    public function recentSharedVersions(int $organizationId, int $projectId): array
    {
        return [];
    }

    public function respond(int $organizationId, int $projectId, int $versionId, string $author, string $body, ?string $decision = null): bool
    {
        return false;
    }

    /** @return array<string,mixed> */
    public function updates(int $organizationId, int $projectId): array
    {
        return [];
    }

    public function decideUpdate(int $organizationId, int $projectId, string $kind, int $id, int $revision, bool $approve, string $comment, int $userId): void {}

    public function sharedAsset(int $organizationId, int $projectId, int $versionId): ?int
    {
        return null;
    }

    public function markUpdatesSeen(int $organizationId, int $projectId): void {}
}
