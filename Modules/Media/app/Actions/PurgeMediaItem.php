<?php

namespace Modules\Media\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Media\Models\MediaEvent;
use Modules\Media\Models\MediaItem;
use Modules\Media\Queries\QueryMediaUsage;
use Modules\Media\Services\PublicCopies;

final class PurgeMediaItem
{
    public function __construct(private readonly QueryMediaUsage $usage) {}

    public function handle(
        Organization $organization,
        MediaItem $item,
        Membership $actor,
    ): void {
        if ($item->organization_id !== $organization->id || $actor->organization_id !== $organization->id) {
            throw new InvalidArgumentException('Item and actor must belong to the active organisation.');
        }

        if ($this->usage->hasActiveBlockers($organization, $item->id)) {
            throw new InvalidArgumentException('Cannot purge media item while an active legal hold or usage reference exists.');
        }

        app(PublicCopies::class)->withdraw($item);

        DB::transaction(static function () use ($organization, $item, $actor): void {
            $libraryId = $item->library_id;
            $itemId = $item->id;

            // Break circular current_version_id FK before deleting versions/item.
            $item->update(['current_version_id' => null]);

            $versionIds = DB::table('media_versions')
                ->where('organization_id', $organization->id)
                ->where('item_id', $itemId)
                ->pluck('id')
                ->all();

            if ($versionIds !== []) {
                DB::table('media_rights')->where('organization_id', $organization->id)->whereIn('version_id', $versionIds)->delete();
                DB::table('media_consents')->where('organization_id', $organization->id)->whereIn('version_id', $versionIds)->delete();
                DB::table('media_shares')->where('organization_id', $organization->id)->whereIn('version_id', $versionIds)->delete();
                DB::table('media_translations')->where('organization_id', $organization->id)->whereIn('version_id', $versionIds)->delete();
                DB::table('media_renditions')->where('organization_id', $organization->id)->whereIn('version_id', $versionIds)->delete();
                DB::table('media_versions')->where('organization_id', $organization->id)->whereIn('id', $versionIds)->delete();
            }

            DB::table('media_holds')->where('organization_id', $organization->id)->where('item_id', $itemId)->delete();
            DB::table('media_item_tags')->where('organization_id', $organization->id)->where('item_id', $itemId)->delete();
            DB::table('media_collection_entries')->where('organization_id', $organization->id)->where('item_id', $itemId)->delete();
            DB::table('media_grants')->where('organization_id', $organization->id)->where('item_id', $itemId)->delete();
            DB::table('media_events')->where('organization_id', $organization->id)->where('item_id', $itemId)->update(['item_id' => null]);

            $item->delete();

            MediaEvent::create([
                'organization_id' => $organization->id,
                'library_id' => $libraryId,
                'item_id' => null,
                'member_id' => $actor->id,
                'action' => 'purge',
                'outcome' => 'allowed',
                'request_id' => (string) Str::uuid(),
                'occurred_at' => now(),
                'context' => ['purged_item_id' => $itemId],
            ]);
        });
    }
}
