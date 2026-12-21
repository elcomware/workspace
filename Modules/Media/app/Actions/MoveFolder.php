<?php

namespace Modules\Media\Actions;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Media\Exceptions\DuplicateFolder;
use Modules\Media\Models\MediaEvent;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaLibrary;

final class MoveFolder
{
    public function handle(User $actor, MediaLibrary $library, MediaFolder $folder, ?int $targetParentId): MediaFolder
    {
        abort_unless($folder->library_id === $library->id && $folder->trashed_at === null, 404);

        try {
            return DB::transaction(function () use ($actor, $library, $folder, $targetParentId): MediaFolder {
                $current = MediaLibrary::query()->lockForUpdate()->findOrFail($library->id);
                Gate::forUser($actor)->authorize('createFolder', $current);

                $locked = $current->folders()->whereNull('trashed_at')->lockForUpdate()->findOrFail($folder->id);
                $oldPath = $locked->path !== '' ? $locked->path : '/'.$locked->id.'/';
                $oldDepth = $locked->depth;

                $target = null;
                if ($targetParentId !== null) {
                    if ($targetParentId === $locked->id) {
                        throw ValidationException::withMessages(['parent_id' => 'A folder cannot be moved into itself.']);
                    }
                    $target = $current->folders()->whereNull('trashed_at')->lockForUpdate()->findOrFail($targetParentId);
                    $targetPath = $target->path !== '' ? $target->path : '/'.$target->id.'/';
                    if (str_starts_with($targetPath, $oldPath)) {
                        throw ValidationException::withMessages(['parent_id' => 'Cannot move a folder into one of its own subfolders.']);
                    }
                }

                if ($locked->parent_id === $targetParentId) {
                    return $locked;
                }

                $newPath = $target !== null ? $target->path.$locked->id.'/' : '/'.$locked->id.'/';
                $newDepth = $target !== null ? $target->depth + 1 : 0;
                $depthDelta = $newDepth - $oldDepth;
                $lastPos = (int) ($current->folders()->where('parent_id', $targetParentId)->max('position') ?? -1);

                $locked->forceFill([
                    'parent_id' => $targetParentId,
                    'path' => $newPath,
                    'depth' => $newDepth,
                    'position' => $lastPos + 1,
                ])->saveOrFail();

                // Update materialised path and depth on all descendants.
                $descendants = MediaFolder::query()
                    ->where('organization_id', $current->organization_id)
                    ->where('library_id', $current->id)
                    ->where('id', '!=', $locked->id)
                    ->where('path', 'like', $oldPath.'%')
                    ->lockForUpdate()
                    ->get();

                foreach ($descendants as $child) {
                    $updatedPath = $newPath.substr($child->path, strlen($oldPath));
                    $child->forceFill([
                        'path' => $updatedPath,
                        'depth' => max(0, $child->depth + $depthDelta),
                    ])->saveOrFail();
                }

                MediaEvent::create([
                    'organization_id' => $current->organization_id,
                    'library_id' => $current->id,
                    'member_id' => $current->owner_id,
                    'action' => 'move',
                    'outcome' => 'allowed',
                    'request_id' => (string) Str::uuid(),
                    'occurred_at' => now(),
                    'context' => [
                        'folder_id' => $locked->id,
                        'from_path' => $oldPath,
                        'to_path' => $newPath,
                        'descendants_updated' => $descendants->count(),
                    ],
                ]);

                return $locked->refresh();
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            if (! str_contains($e->getMessage(), 'media_active_folder')) {
                throw $e;
            }
            throw new DuplicateFolder('A folder with this name already exists at the destination.', previous: $e);
        }
    }
}
