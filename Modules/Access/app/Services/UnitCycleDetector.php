<?php

namespace Modules\Access\Services;

use App\Models\Organization;
use Modules\Access\Models\Unit;

final class UnitCycleDetector
{
    public function wouldCreateCycle(Organization $organization, ?int $unitId, ?int $parentId): bool
    {
        if ($parentId === null) {
            return false;
        }

        if ($unitId !== null && $unitId === $parentId) {
            return true;
        }

        $visited = [];
        if ($unitId !== null) {
            $visited[$unitId] = true;
        }

        $cursor = $parentId;
        while ($cursor !== null) {
            if (isset($visited[$cursor])) {
                return true;
            }

            $visited[$cursor] = true;
            $parent = Unit::query()
                ->where('organization_id', $organization->id)
                ->whereKey($cursor)
                ->value('parent_id');

            $cursor = $parent === null ? null : (int) $parent;
        }

        return false;
    }
}
