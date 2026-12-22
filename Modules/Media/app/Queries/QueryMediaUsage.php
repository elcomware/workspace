<?php

namespace Modules\Media\Queries;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;

final class QueryMediaUsage
{
    /**
     * @return array<int, array{asset_id: int, item_id: int|null, version_id: int|null, source_type: string, source_id: int, slot: string}>
     */
    public function forItem(Organization $organization, int $itemId): array
    {
        return $this->forPage([$organization->id => [$itemId]])[$organization->id][$itemId] ?? [];
    }

    /**
     * @param  array<int, non-empty-list<int>>  $itemIdsByOrganization  Only items already authorized for the current page.
     * @return array<int, array<int, list<array{asset_id: int, item_id: int, version_id: int|null, source_type: string, source_id: int, slot: string}>>>
     */
    public function forPage(array $itemIdsByOrganization): array
    {
        if ($itemIdsByOrganization === []) {
            return [];
        }

        $rows = DB::table('media_usage')
            ->select(['organization_id', 'asset_id', 'item_id', 'version_id', 'source_type', 'source_id', 'slot'])
            ->where(static function ($scope) use ($itemIdsByOrganization): void {
                foreach ($itemIdsByOrganization as $organizationId => $itemIds) {
                    $scope->orWhere(static fn ($pair) => $pair
                        ->where('organization_id', $organizationId)
                        ->whereIn('item_id', $itemIds));
                }
            })
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $organizationId = (int) $row->organization_id;
            $itemId = (int) $row->item_id;
            $result[$organizationId][$itemId][] = [
                'asset_id' => (int) $row->asset_id,
                'item_id' => $itemId,
                'version_id' => $row->version_id !== null ? (int) $row->version_id : null,
                'source_type' => (string) $row->source_type,
                'source_id' => (int) $row->source_id,
                'slot' => (string) $row->slot,
            ];
        }

        return $result;
    }

    public function hasActiveBlockers(Organization $organization, int $itemId): bool
    {
        $hasHold = DB::table('media_holds')
            ->where('organization_id', $organization->id)
            ->where('item_id', $itemId)
            ->whereNull('released_at')
            ->exists();

        if ($hasHold) {
            return true;
        }

        return DB::table('media_usage')
            ->where('organization_id', $organization->id)
            ->where('item_id', $itemId)
            ->exists();
    }
}
