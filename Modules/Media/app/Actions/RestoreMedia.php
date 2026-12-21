<?php

namespace Modules\Media\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Modules\Media\Models\MediaEvent;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;

final class RestoreMedia
{
    public function restoreItem(User $actor, MediaItem $item): MediaItem
    {
        $library = MediaLibrary::query()->findOrFail($item->library_id);
        Gate::forUser($actor)->authorize('createFolder', $library);

        return DB::transaction(function () use ($item, $library): MediaItem {
            $library = MediaLibrary::query()->lockForUpdate()->findOrFail($library->id);
            // Also restore ancestor folders if trashed so the item becomes reachable.
            $folder = MediaFolder::query()->find($item->folder_id);
            if ($folder instanceof MediaFolder && $folder->trashed_at !== null) {
                $ids = array_values(array_filter(array_map('intval', explode('/', trim($folder->path, '/')))));
                if ($ids !== []) {
                    MediaFolder::query()->where('library_id', $library->id)->whereIn('id', $ids)->update(['trashed_at' => null]);
                }
            }

            $item->forceFill([
                'trashed_at' => null,
                'trashed_by' => null,
                'status' => $item->current_version_id !== null ? 'ready' : 'draft',
            ])->save();

            $library->checkCapacity(0);
            MediaEvent::create([
                'organization_id' => $item->organization_id,
                'library_id' => $library->id,
                'item_id' => $item->id,
                'member_id' => $library->owner_id,
                'action' => 'restore',
                'outcome' => 'allowed',
                'request_id' => (string) Str::uuid(),
                'occurred_at' => now(),
                'context' => ['type' => 'item'],
            ]);

            return $item->refresh();
        });
    }

    public function restoreFolder(User $actor, MediaFolder $folder): MediaFolder
    {
        $library = MediaLibrary::query()->findOrFail($folder->library_id);
        Gate::forUser($actor)->authorize('createFolder', $library);

        return DB::transaction(function () use ($folder, $library): MediaFolder {
            $library = MediaLibrary::query()->lockForUpdate()->findOrFail($library->id);
            $path = $folder->path !== '' ? $folder->path : '/'.$folder->id.'/';
            $ancestorIds = array_values(array_filter(array_map('intval', explode('/', trim($path, '/')))));
            if ($ancestorIds !== []) {
                MediaFolder::query()->where('library_id', $library->id)->whereIn('id', $ancestorIds)->update(['trashed_at' => null]);
            }

            MediaFolder::query()
                ->where('library_id', $library->id)
                ->where('path', 'like', $path.'%')
                ->update(['trashed_at' => null]);

            $folderIds = MediaFolder::query()
                ->where('library_id', $library->id)
                ->where('path', 'like', $path.'%')
                ->pluck('id')
                ->all();

            MediaItem::query()
                ->whereIn('folder_id', $folderIds)
                ->whereNotNull('trashed_at')
                ->update(['trashed_at' => null, 'trashed_by' => null, 'status' => 'ready']);

            $library->checkCapacity(0);
            MediaEvent::create([
                'organization_id' => $folder->organization_id,
                'library_id' => $library->id,
                'member_id' => $library->owner_id,
                'action' => 'restore',
                'outcome' => 'allowed',
                'request_id' => (string) Str::uuid(),
                'occurred_at' => now(),
                'context' => ['type' => 'folder', 'folder_id' => $folder->id],
            ]);

            return $folder->refresh();
        });
    }
}
