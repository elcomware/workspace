<?php

namespace Modules\Publishing\Services;

use App\Models\Organization;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\MenuItem;
use Modules\Publishing\Models\Page;

final class HierarchyGuard
{
    public function localeFallbackCreatesCycle(Organization $organization, ?int $localeId, ?int $fallbackId): bool
    {
        return $this->hasCycle($organization, Locale::class, 'fallback_id', $localeId, $fallbackId);
    }

    public function pageParentCreatesCycle(Organization $organization, ?int $pageId, ?int $parentId): bool
    {
        return $this->hasCycle($organization, Page::class, 'parent_id', $pageId, $parentId);
    }

    public function menuItemParentCreatesCycle(Organization $organization, ?int $itemId, ?int $parentId): bool
    {
        return $this->hasCycle($organization, MenuItem::class, 'parent_id', $itemId, $parentId);
    }

    /** @return array<int, Locale> */
    public function resolveFallbackChain(Locale $locale): array
    {
        $chain = [];
        $visited = [];
        $current = $locale;

        while ($current !== null && ! isset($visited[$current->id])) {
            $visited[$current->id] = true;
            $chain[] = $current;

            if ($current->fallback_id === null) {
                break;
            }

            $current = Locale::query()
                ->where('organization_id', $locale->organization_id)
                ->find($current->fallback_id);
        }

        return $chain;
    }

    /** @param class-string<Locale|Page|MenuItem> $modelClass */
    private function hasCycle(
        Organization $organization,
        string $modelClass,
        string $parentColumn,
        ?int $nodeId,
        ?int $parentId,
    ): bool {
        if ($parentId === null) {
            return false;
        }

        if ($nodeId !== null && $nodeId === $parentId) {
            return true;
        }

        $visited = [];
        if ($nodeId !== null) {
            $visited[$nodeId] = true;
        }

        $cursor = $parentId;
        while ($cursor !== null) {
            if (isset($visited[$cursor])) {
                return true;
            }

            $visited[$cursor] = true;
            $next = $modelClass::query()
                ->where('organization_id', $organization->id)
                ->whereKey($cursor)
                ->value($parentColumn);

            $cursor = $next === null ? null : (int) $next;
        }

        return false;
    }
}
