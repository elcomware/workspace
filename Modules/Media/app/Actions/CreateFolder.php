<?php

namespace Modules\Media\Actions;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Media\Classes\FolderName;
use Modules\Media\Exceptions\DuplicateFolder;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaLibrary;

final class CreateFolder
{
    public function handle(User $actor, MediaLibrary $library, FolderName $name, ?int $parentId): MediaFolder
    {
        try {
            return DB::transaction(function () use ($actor, $library, $name, $parentId) {
                // Serialize sibling ordering and recheck ownership at write time.
                $current = MediaLibrary::query()->lockForUpdate()->findOrFail($library->id);
                DB::table('memberships')->where('id', $current->owner_id)->sharedLock()->firstOrFail();
                Gate::forUser($actor)->authorize('createFolder', $current);
                $parent = null;
                if ($parentId !== null) {
                    $parent = $current->folders()->whereNull('trashed_at')->lockForUpdate()->findOrFail($parentId);
                }
                $last = $current->folders()->where('parent_id', $parentId)->max('position');
                $folder = new MediaFolder;
                $folder->organization_id = $current->organization_id;
                $folder->library_id = $current->id;
                $folder->parent_id = $parentId;
                $folder->name = $name->value;
                $folder->created_by = (int) DB::table('memberships')->where('organization_id', $current->organization_id)->where('user_id', $actor->id)->where('status', 'active')->value('id');
                $folder->inherit_access = $parent !== null ? $parent->inherit_access : ! (bool) ($current->restricted_root ?? false);
                $folder->position = ($last ?? -1) + 1;
                $folder->path = '/';
                $folder->depth = $parent !== null ? $parent->depth + 1 : 0;
                $folder->saveOrFail();

                $path = $parent !== null ? $parent->path.$folder->id.'/' : '/'.$folder->id.'/';
                $folder->forceFill(['path' => $path])->saveOrFail();

                return $folder;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            if (! str_contains($e->getMessage(), 'media_active_folder')) {
                throw $e;
            }
            throw new DuplicateFolder('A folder with this name already exists here.', previous: $e);
        }
    }
}
