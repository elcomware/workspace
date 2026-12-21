<?php

namespace App\Contracts\Documents;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Container\Attributes\Bind;

/**
 * The organisation's saved correspondence. Other areas draft documents here
 * (job offers, mailings) and refer to a saved version by its id.
 * Implemented by the Documents module.
 */
#[Bind(NullDocumentLibrary::class)]
interface DocumentLibrary
{
    /** Save a new draft document with its first version; returns the version id (0 when unavailable). */
    public function draft(Organization $organization, Membership $author, string $kind, string $title, string $body): int;

    /** True when the version exists in the organisation. */
    public function hasVersion(int $organizationId, int $versionId): bool;

    /**
     * Versions keyed by id; ids outside the organisation are left out.
     *
     * @param  array<int, int|null>  $versionIds
     * @return array<int, SavedVersion>
     */
    public function versions(int $organizationId, array $versionIds): array;

    /** @return list<SavedVersion> Most recent versions first. */
    public function recentVersions(int $organizationId, int $limit = 50): array;
}
