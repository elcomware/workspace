<?php

namespace App\Contracts\Documents;

use Illuminate\Container\Attributes\Bind;

/**
 * Saved revisions of studio documents (for mailing, attaching, linking).
 * Implemented by the Documents module.
 */
#[Bind(NullDocumentRevisions::class)]
interface DocumentRevisions
{
    /** @return list<DocumentRevision> Newest first. */
    public function recent(int $organizationId, int $limit = 50): array;

    /**
     * @param  list<int>  $ids
     * @return array<int, DocumentRevision> Keyed by revision id; unknown ids are left out.
     */
    public function find(int $organizationId, array $ids): array;

    public function exists(int $organizationId, int $id): bool;
}
