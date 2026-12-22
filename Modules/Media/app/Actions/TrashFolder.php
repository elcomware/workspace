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
use Modules\Media\Services\PublicCopies;

final class TrashFolder
{
    public function handle(User $actor, MediaLibrary $library, MediaFolder $folder, bool $onlyEmpty = false): int
    {
        abort_unless($folder->library_id === $library->id && $folder->trashed_at === null, 404);

        return DB::transaction(function () use ($actor, $library, $folder, $onlyEmpty): int {
            $current = MediaLibrary::query()->lockForUpdate()->findOrFail($library->id);
            Gate::forUser($actor)->authorize('createFolder', $current);
            $locked = $current->folders()->whereNull('trashed_at')->lockForUpdate()->findOrFail($folder->id);
            $path = $locked->path !== '' ? $locked->path : '/'.$locked->id.'/';

            $folderIds = MediaFolder::query()
                ->where('organization_id', $current->organization_id)
                ->where('library_id', $current->id)
                ->where('path', 'like', $path.'%')
                ->whereNull('trashed_at')
                ->pluck('id')
                ->all();

            if ($onlyEmpty && (count($folderIds) > 1 || MediaItem::where('folder_id', $locked->id)->whereNull('trashed_at')->exists())) {
                throw ValidationException::withMessages(['folder' => 'Move the files and subfolders out before deleting this folder.']);
            }
            $held = DB::table('media_holds as mh')
                ->join('media_items as mi', 'mi.id', '=', 'mh.item_id')
                ->where('mh.organization_id', $current->organization_id)
                ->whereIn('mi.folder_id', $folderIds)
                ->whereNull('mh.released_at')
                ->exists();

            if ($held) {
                throw ValidationException::withMessages(['folder' => 'Cannot trash this folder while an item inside has an active legal hold.']);
            }

            $now = now();
            app(PublicCopies::class)->withdrawByItemIds(array_values(array_map('intval', MediaItem::query()->whereIn('folder_id', $folderIds)->pluck('id')->all())), recoverOnRollback: true);
            MediaFolder::query()->whereIn('id', $folderIds)->update(['trashed_at' => $now]);
            $itemsTrashed = MediaItem::query()
                ->whereIn('folder_id', $folderIds)
                ->whereNull('trashed_at')
                ->update(['trashed_at' => $now, 'trashed_by' => $current->owner_id, 'status' => 'trashed']);

            MediaEvent::create([
                'organization_id' => $current->organization_id,
                'library_id' => $current->id,
                'member_id' => $current->owner_id,
                'action' => 'trash',
                'outcome' => 'allowed',
                'request_id' => (string) Str::uuid(),
                'occurred_at' => $now,
                'context' => ['folder_id' => $locked->id, 'folders_trashed' => count($folderIds), 'items_trashed' => $itemsTrashed],
            ]);

            return $itemsTrashed;
        }, 3);
    }
}
