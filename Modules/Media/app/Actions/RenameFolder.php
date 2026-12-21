<?php

namespace Modules\Media\Actions;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Modules\Media\Classes\FolderName;
use Modules\Media\Exceptions\DuplicateFolder;
use Modules\Media\Models\MediaEvent;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaLibrary;

final class RenameFolder
{
    public function handle(User $actor, MediaLibrary $library, MediaFolder $folder, FolderName $name): MediaFolder
    {
        abort_unless($folder->library_id === $library->id && $folder->trashed_at === null, 404);

        try {
            return DB::transaction(function () use ($actor, $library, $folder, $name): MediaFolder {
                $current = MediaLibrary::query()->lockForUpdate()->findOrFail($library->id);
                Gate::forUser($actor)->authorize('createFolder', $current);
                $locked = $current->folders()->whereNull('trashed_at')->lockForUpdate()->findOrFail($folder->id);
                $previous = $locked->name;
                $locked->forceFill(['name' => $name->value])->saveOrFail();

                MediaEvent::create([
                    'organization_id' => $current->organization_id,
                    'library_id' => $current->id,
                    'member_id' => $current->owner_id,
                    'action' => 'edit',
                    'outcome' => 'allowed',
                    'request_id' => (string) Str::uuid(),
                    'occurred_at' => now(),
                    'context' => ['folder_id' => $locked->id, 'from' => $previous, 'to' => $name->value],
                ]);

                return $locked;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            if (! str_contains($e->getMessage(), 'media_active_folder')) {
                throw $e;
            }
            throw new DuplicateFolder('A folder with this name already exists here.', previous: $e);
        }
    }
}
