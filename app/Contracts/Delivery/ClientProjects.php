<?php

namespace App\Contracts\Delivery;

use Illuminate\Container\Attributes\Bind;

/**
 * Projects, their shared deliverable versions and the client's review of them.
 * The client portal and the support desk read and answer through it.
 * Implemented by the Delivery module.
 */
#[Bind(NullClientProjects::class)]
interface ClientProjects
{
    /** @return list<ClientProject> Projects sorted by name. */
    public function projects(int $organizationId): array;

    /**
     * @param  list<int>  $projectIds
     * @return list<ClientProject>
     */
    public function sharedProjects(int $organizationId, array $projectIds): array;

    /** @return list<ClientProject> At most 25 scoped invitation choices. */
    public function invitationChoices(int $organizationId, string $search): array;

    public function find(int $organizationId, int $projectId): ?ClientProject;

    /**
     * Versions the team shared for client review, newest first. Empty while client review is closed.
     *
     * @return list<ClientVersion>
     */
    public function sharedVersions(int $organizationId, int $projectId): array;

    /** @return list<array{id:int,title:string,created:string,status:string,native:bool}> Two latest shared version summaries; no comments or private files. */
    public function recentSharedVersions(int $organizationId, int $projectId): array;

    /**
     * Records client feedback on a shared version, optionally with a decision.
     * Returns false when the version is not shared with the client of that project.
     *
     * @param  'approved'|'changes_requested'|null  $decision
     */
    public function respond(int $organizationId, int $projectId, int $versionId, string $author, string $body, ?string $decision = null): bool;

    /** @return array<string,mixed> */
    public function updates(int $organizationId, int $projectId): array;

    public function decideUpdate(int $organizationId, int $projectId, string $kind, int $id, int $revision, bool $approve, string $comment, int $userId): void;

    public function sharedAsset(int $organizationId, int $projectId, int $versionId): ?int;

    public function markUpdatesSeen(int $organizationId, int $projectId): void;
}
