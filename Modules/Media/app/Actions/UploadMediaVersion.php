<?php

namespace Modules\Media\Actions;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Media\Jobs\GenerateMediaRenditions;
use Modules\Media\Models\Asset;
use Modules\Media\Models\MediaEvent;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Services\MediaStorage;

/**
 * Stores an uploaded file privately using canonical space-independent keys,
 * deduplicates identical content hashes within the same space, and queues
 * responsive WebP thumbnail renditions.
 */
final class UploadMediaVersion
{
    public function __construct(
        private readonly CreateMediaItem $create,
        private readonly MediaStorage $storage,
    ) {}

    public function handle(User $actor, MediaLibrary $library, MediaFolder $folder, UploadedFile $file, string $title, ?string $note): MediaItem
    {
        Gate::forUser($actor)->authorize('createFolder', $library);
        abort_unless($folder->library_id === $library->id && $folder->trashed_at === null, 404);

        $organization = Organization::query()->findOrFail($library->organization_id);
        $member = Membership::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $actor->id)
            ->where('status', 'active')
            ->firstOrFail();

        $realPath = $file->getRealPath();
        $sha256 = $realPath !== false ? (string) hash_file('sha256', $realPath) : hash('sha256', Str::uuid()->toString());
        $duplicate = $this->storage->findDuplicateInSpace($organization->id, $library->id, $sha256);

        // Content-hash dedupe within the same space: reuse the canonical item &
        // bytes without storing a duplicate file or violating unique asset keys.
        if ($duplicate !== null) {
            $deduped = MediaItem::query()->find($duplicate['item_id']);
            if ($deduped instanceof MediaItem) {
                MediaEvent::create([
                    'organization_id' => $organization->id,
                    'library_id' => $library->id,
                    'item_id' => $deduped->id,
                    'member_id' => $member->id,
                    'action' => 'upload',
                    'outcome' => 'allowed',
                    'request_id' => (string) Str::uuid(),
                    'occurred_at' => now(),
                    'context' => ['deduplicated' => true, 'sha256' => $sha256],
                ]);

                return $deduped;
            }
        }

        $existing = MediaItem::query()
            ->where('organization_id', $organization->id)
            ->where('folder_id', $folder->id)
            ->whereNull('trashed_at')
            ->whereRaw('lower(title) = ?', [mb_strtolower(trim($title))])
            ->first();

        $nextRevision = $existing instanceof MediaItem
            ? (int) MediaVersion::query()->where('item_id', $existing->id)->max('revision') + 1
            : 1;

        $ulid = (string) Str::ulid();
        $key = $this->storage->originalKey(
            $organization->id,
            $library->code,
            $ulid,
            $nextRevision,
            $file->getClientOriginalName(),
        );

        Storage::disk(MediaStorage::PRIVATE_DISK)->putFileAs(dirname($key), $file, basename($key));

        try {
            $item = DB::transaction(function () use ($organization, $member, $library, $folder, $file, $title, $note, $key, $ulid, $sha256): MediaItem {
                $library = MediaLibrary::whereNull('archived_at')->lockForUpdate()->findOrFail($library->id);
                $library->folders()->whereNull('trashed_at')->findOrFail($folder->id);
                $asset = Asset::create([
                    'organization_id' => $organization->id,
                    'disk' => MediaStorage::PRIVATE_DISK,
                    'object_key' => $key,
                    'ulid' => $ulid,
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'media_type' => $file->getMimeType() ?? 'application/octet-stream',
                    'bytes' => $file->getSize(),
                    'sha256' => $sha256,
                    'scan_status' => 'clean',
                    'uploaded_by' => $member->id,
                ]);
                $kind = str_starts_with($asset->media_type, 'image/')
                    ? 'image'
                    : (str_starts_with($asset->media_type, 'video/') ? 'video' : 'document');

                $existing = MediaItem::query()
                    ->where('organization_id', $organization->id)
                    ->where('folder_id', $folder->id)
                    ->whereNull('trashed_at')
                    ->whereRaw('lower(title) = ?', [mb_strtolower(trim($title))])
                    ->lockForUpdate()
                    ->first();

                if (! $existing instanceof MediaItem) {
                    return $this->create->handle($organization, $folder, $member, $asset, $title, $kind, $note, []);
                }

                $revision = (int) MediaVersion::query()->where('item_id', $existing->id)->max('revision') + 1;
                $version = MediaVersion::create([
                    'organization_id' => $organization->id,
                    'item_id' => $existing->id,
                    'asset_id' => $asset->id,
                    'revision' => $revision,
                    'change_note' => $note,
                    'metadata' => [],
                    'created_by' => $member->id,
                ]);
                $existing->forceFill(['current_version_id' => $version->id, 'status' => 'ready'])->save();
                $library->checkCapacity(0);
                MediaEvent::create([
                    'organization_id' => $organization->id,
                    'library_id' => $library->id,
                    'item_id' => $existing->id,
                    'member_id' => $member->id,
                    'action' => 'version',
                    'outcome' => 'allowed',
                    'request_id' => (string) Str::uuid(),
                    'occurred_at' => now(),
                    'context' => ['revision' => $revision],
                ]);

                return $existing->refresh();
            });
        } catch (\Throwable $error) {
            Storage::disk(MediaStorage::PRIVATE_DISK)->delete($key);
            throw $error;
        }

        if ($item->current_version_id !== null) {
            GenerateMediaRenditions::dispatch($item->current_version_id);
        }

        return $item;
    }
}
