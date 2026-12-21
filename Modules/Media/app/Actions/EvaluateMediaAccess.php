<?php

namespace Modules\Media\Actions;

use App\Models\Membership;
use Illuminate\Support\Facades\DB;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaGrant;
use Modules\Media\Models\MediaItem;

final class EvaluateMediaAccess
{
    /**
     * Policy order per docs/Media.md:
     * 1. Reject non-active membership or cross-org access.
     * 2. Walk item -> folder ancestors stopping at inherit_access = false.
     * 3. Explicit deny wins over allow. Missing permission denies.
     */
    public function allows(
        Membership $membership,
        MediaItem $item,
        string $action,
    ): bool {
        if ($membership->status !== 'active' || $membership->organization_id !== $item->organization_id) {
            return false;
        }

        if ($item->trashed_at !== null && ! in_array($action, ['restore', 'purge'], true)) {
            return false;
        }

        $now = now();
        $roleIds = DB::table('role_assignments')
            ->where('organization_id', $membership->organization_id)
            ->where('member_id', $membership->id)
            ->where('starts', '<=', $now)
            ->where(static function ($q) use ($now): void {
                $q->whereNull('ends')->orWhere('ends', '>', $now);
            })
            ->pluck('role_id')
            ->all();

        $teamIds = DB::table('team_members')
            ->where('organization_id', $membership->organization_id)
            ->where('member_id', $membership->id)
            ->pluck('team_id')
            ->all();

        $unitIds = DB::table('role_assignments')
            ->where('organization_id', $membership->organization_id)
            ->where('member_id', $membership->id)
            ->whereNotNull('unit_id')
            ->pluck('unit_id')
            ->all();

        $folderChain = [];
        $reachesLibrary = true;
        $folder = MediaFolder::query()
            ->where('organization_id', $item->organization_id)
            ->find($item->folder_id);

        $visited = [];
        while ($folder !== null && ! in_array($folder->id, $visited, true)) {
            $visited[] = $folder->id;
            $folderChain[] = $folder->id;
            if (! $folder->inherit_access) {
                $reachesLibrary = false;
                break;
            }
            $folder = $folder->parent_id !== null
                ? MediaFolder::query()->where('organization_id', $item->organization_id)->find($folder->parent_id)
                : null;
        }

        $grants = MediaGrant::query()
            ->where('organization_id', $item->organization_id)
            ->where('library_id', $item->library_id)
            ->where('action', $action)
            ->whereNull('revoked_at')
            ->where('starts_at', '<=', $now)
            ->where(static function ($q) use ($now): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>', $now);
            })
            ->where(static function ($q) use ($membership, $roleIds, $teamIds, $unitIds): void {
                $q->where('member_id', $membership->id);
                if ($roleIds !== []) {
                    $q->orWhereIn('role_id', $roleIds);
                }
                if ($teamIds !== []) {
                    $q->orWhereIn('team_id', $teamIds);
                }
                if ($unitIds !== []) {
                    $q->orWhereIn('unit_id', $unitIds);
                }
            })
            ->get();

        $allowed = false;
        foreach ($grants as $grant) {
            $matches = false;
            if ($grant->item_id !== null && $grant->item_id === $item->id) {
                $matches = true;
            } elseif ($grant->folder_id !== null && in_array($grant->folder_id, $folderChain, true)) {
                $matches = true;
            } elseif ($grant->item_id === null && $grant->folder_id === null && $reachesLibrary) {
                $matches = true;
            }

            if (! $matches) {
                continue;
            }

            if ($grant->effect === 'deny') {
                return false;
            }

            if ($grant->effect === 'allow') {
                $allowed = true;
            }
        }

        return $allowed;
    }
}
