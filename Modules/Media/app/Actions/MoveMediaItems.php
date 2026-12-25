<?php

namespace Modules\Media\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Media\Models\MediaEvent;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Services\DigitalReleases\PrivateReleaseEligibility;
use Modules\Media\Services\ProjectPrivacy;
use Modules\Media\Services\PublicCopies;

final class MoveMediaItems
{
    /** @param  list<int>  $itemIds */
    public function handle(User $actor, array $itemIds, MediaFolder $targetFolder): int
    {
        $targetLibrary = MediaLibrary::query()->findOrFail($targetFolder->library_id);
        Gate::forUser($actor)->authorize('createFolder', $targetLibrary);
        abort_if($targetFolder->trashed_at !== null, 404);

        return DB::transaction(function () use ($actor, $itemIds, $targetFolder, $targetLibrary): int {
            $targetLibrary = MediaLibrary::query()->whereNull('archived_at')->lockForUpdate()->findOrFail($targetLibrary->id);
            $targetFolder = $targetLibrary->folders()->whereNull('trashed_at')->lockForUpdate()->findOrFail($targetFolder->id);
            $internal = ProjectPrivacy::restricted($targetLibrary, $targetFolder);
            $items = MediaItem::query()
                ->where('organization_id', $targetLibrary->organization_id)
                ->whereIn('id', $itemIds)->orderBy('id')->lockForUpdate()
                ->whereNull('trashed_at')
                ->get();

            $moved = 0;
            foreach ($items as $item) {
                $sourceLibrary = MediaLibrary::query()->find($item->library_id);
                if (! $sourceLibrary instanceof MediaLibrary) {
                    continue;
                }
                if (! Gate::forUser($actor)->allows('createFolder', $sourceLibrary)) {
                    continue;
                }
                if ($item->library_id === $targetLibrary->id && $item->folder_id === $targetFolder->id) {
                    continue;
                }
                $sourceId = $item->library_id;
                $detached = [];
                if ($item->library_id !== $targetLibrary->id) {
                    if ($sourceLibrary->code === PrivateReleaseEligibility::SPACE || $targetLibrary->code === PrivateReleaseEligibility::SPACE) {
                        throw ValidationException::withMessages(['item' => 'Upload release files directly into the private release space; cross-space moves are not allowed.']);
                    }
                    $targetLibrary->checkCapacity((int) DB::table('media_versions as v')->join('assets as a', 'a.id', '=', 'v.asset_id')->where('v.id', $item->current_version_id)->value('a.bytes'));
                    // Both composite keys are immediate. Detach just the locked
                    // references until the new parent key exists in this transaction.
                    foreach (['media_events', 'media_grants'] as $table) {
                        $ids = DB::table($table)->where('item_id', $item->id)->lockForUpdate()->pluck('id');
                        $detached[$table] = $ids;
                        if ($table === 'media_grants') {
                            DB::table($table)->whereIn('id', $ids)->whereNull('revoked_at')->update(['revoked_at' => now()]);
                        }
                        DB::table($table)->whereIn('id', $ids)->update(['item_id' => null]);
                    }
                    if (! $targetLibrary->allowsPublicCopies()) {
                        DB::table('media_shares')->whereIn('version_id', $item->versions()->select('id'))->whereNull('revoked_at')->update(['revoked_at' => now()]);
                    }
                    // The existing saved hook withdraws copies on every
                    // cross-space move. Unlink first with rollback protection.
                    app(PublicCopies::class)->withdraw($item, recoverOnRollback: true);
                }
                if ($internal) {
                    ProjectPrivacy::restrict($item);
                }
                $fromFolderId = $item->folder_id;
                $item->forceFill([
                    'library_id' => $targetLibrary->id,
                    'folder_id' => $targetFolder->id,
                ])->save();

                foreach ($detached as $table => $ids) {
                    DB::table($table)->whereIn('id', $ids)->update(['library_id' => $targetLibrary->id, 'item_id' => $item->id]);
                }
                MediaEvent::create([
                    'organization_id' => $targetLibrary->organization_id,
                    'library_id' => $targetLibrary->id,
                    'item_id' => $item->id,
                    'member_id' => $targetLibrary->owner_id,
                    'action' => 'move',
                    'outcome' => 'allowed',
                    'request_id' => (string) Str::uuid(),
                    'occurred_at' => now(),
                    'context' => ['from_library_id' => $sourceId, 'from_folder_id' => $fromFolderId, 'to_folder_id' => $targetFolder->id],
                ]);
                $moved++;
            }

            return $moved;
        });
    }
}
