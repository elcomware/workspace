<?php

namespace App\Contracts\Documents;

final class NullDocumentRevisions implements DocumentRevisions
{
    public function recent(int $organizationId, int $limit = 50): array
    {
        return [];
    }

    public function find(int $organizationId, array $ids): array
    {
        return [];
    }

    public function exists(int $organizationId, int $id): bool
    {
        return false;
    }
}
