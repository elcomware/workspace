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
        $rows = DB::table('media_usage')
            ->where('organization_id', $organization->id)
            ->where('item_id', $itemId)
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'asset_id' => (int) $row->asset_id,
                'item_id' => $row->item_id !== null ? (int) $row->item_id : null,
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
