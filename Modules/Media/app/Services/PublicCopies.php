<?php

namespace Modules\Media\Services;

use App\Contracts\Media\MediaSlots;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToWriteFile;
use Modules\Media\Models\Asset;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaPublicCopy;
use Modules\Media\Models\MediaRendition;
use Modules\Media\Models\MediaVersion;
use RuntimeException;
use Throwable;

/**
 * The only writer to the public disk. Published copies of an item's current
 * version (the original plus ready renditions) are placed under
 * media/{org}/{space}/{ulid}/{preset}.{ext} and recorded in media_public_copies,
 * so media:doctor can prove nothing else is there. Spaces that are not
 * public-capable (restricted, client, project, internal) can never get one.
 */
final class PublicCopies
{
    /** Renditions that are published next to the original. */
    private const array RENDITIONS = ['thumb_640', 'web_1024'];

    public function __construct(private readonly MediaStorage $storage, private readonly MediaSlots $slots) {}

    public function allows(MediaLibrary $library): bool
    {
        return $library->allowsPublicCopies();
    }

    /**
     * Publishes the item's current version. Replaces copies of older versions.
     *
     * @return array<string, string> preset => public path
     */
    public function publish(MediaItem $item): array
    {
        $library = MediaLibrary::query()->findOrFail($item->library_id);
        if (! $library->allowsPublicCopies()) {
            throw new RuntimeException('Only publishable spaces can hold public copies.');
        }
        if ($item->trashed_at !== null || $item->current_version_id === null) {
            throw new RuntimeException('Trashed or empty items cannot be published.');
        }

        $version = MediaVersion::query()->with('asset')->findOrFail($item->current_version_id);
        $asset = $version->asset;
        if (! $asset instanceof Asset) {
            throw new RuntimeException('The item has no file.');
        }

        $ulid = is_string($asset->ulid) && $asset->ulid !== '' ? $asset->ulid : (string) Str::ulid();
        $sources = ['original' => $asset];
        $isRaster = in_array(strtolower($asset->media_type), ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true);
        if ($isRaster) {
            $renditions = MediaRendition::query()->with('asset')
                ->where('version_id', $version->id)->where('job_status', 'ready')
                ->whereIn('preset', self::RENDITIONS)->get();
            foreach ($renditions as $rendition) {
                if ($rendition->asset instanceof Asset) {
                    $sources[$rendition->preset] = $rendition->asset;
                }
            }
        }

        $publicDisk = Storage::disk(MediaStorage::PUBLIC_DISK);
        $superseded = MediaPublicCopy::query()->where('item_id', $item->id)->where('version_id', '!=', $version->id)->get();
        $supersededPaths = $superseded->pluck('public_path')->flip();
        $newPaths = [];

        try {
            $written = DB::transaction(function () use ($item, $library, $version, $ulid, $sources, $publicDisk, $supersededPaths, &$newPaths): array {
                $written = [];
                foreach ($sources as $preset => $source) {
                    $disk = Storage::disk($this->storage->normalizeDisk($source->disk));
                    if (! $disk->exists($source->object_key)) {
                        if ($preset === 'original') {
                            throw new RuntimeException('The original file is missing from storage.');
                        }

                        continue;
                    }
                    $bytes = $disk->get($source->object_key);
                    if ($bytes === null) {
                        throw new RuntimeException('A file could not be read from private media storage.');
                    }
                    $sha = hash('sha256', $bytes);
                    if (strlen($bytes) !== $source->bytes || ! hash_equals(strtolower((string) $source->sha256), $sha)) {
                        throw new RuntimeException('A private media file does not match its recorded size or checksum. Have an administrator repair storage before publishing.');
                    }

                    $ext = strtolower((string) pathinfo($source->object_key, PATHINFO_EXTENSION));
                    $path = $this->storage->publicCopyKey($item->organization_id, $library->code, $ulid, $preset, $ext !== '' ? $ext : 'bin');
                    if ($supersededPaths->has($path)) {
                        throw new RuntimeException('A replacement cannot overwrite a published file from another version.');
                    }
                    if ($publicDisk->exists($path)) {
                        // URLs are immutable once written. Even a same-version
                        // retry must not attempt an in-place repair.
                        if ($publicDisk->checksum($path, ['checksum_algo' => 'sha256']) !== $sha) {
                            throw new RuntimeException('An existing public file could not be verified. Keep the existing copy and publish a new version or have an administrator repair storage.');
                        }
                    } else {
                        // Include this path even when a driver partially writes before failing.
                        $newPaths[] = $path;
                        if (! $publicDisk->put($path, $bytes)) {
                            throw UnableToWriteFile::atLocation($path, 'Public media storage rejected the write');
                        }
                    }

                    $width = $preset === 'original' ? $version->width_px : $this->renditionWidth($version->id, $preset);
                    $height = $preset === 'original' ? $version->height_px : $this->renditionHeight($version->id, $preset);
                    MediaPublicCopy::query()->updateOrCreate(
                        ['version_id' => $version->id, 'preset' => $preset],
                        [
                            'organization_id' => $item->organization_id,
                            'library_id' => $library->id,
                            'item_id' => $item->id,
                            'public_path' => $path,
                            'media_type' => $source->media_type,
                            'bytes' => strlen($bytes),
                            'width_px' => $width,
                            'height_px' => $height,
                            'sha256' => $sha,
                        ],
                    );
                    $written[$preset] = $path;
                }

                return $written;
            });
        } catch (Throwable $error) {
            // Keep the published version intact. Discard only files created
            // by this attempt if the replacement couldn't be completed.
            foreach ($newPaths as $path) {
                try {
                    if (! $publicDisk->delete($path)) {
                        report(new RuntimeException('Could not clean up an incomplete public copy: '.$path));
                    }
                } catch (Throwable $cleanupError) {
                    report($cleanupError);
                }
            }
            throw $error;
        }

        // New rows are committed even if retiring the old files fails.
        $this->slots->forget($item->organization_id);
        $this->removeWhere($superseded);

        return $written;
    }

    /** Removes every public copy of the item. Returns how many were removed. */
    public function withdraw(MediaItem $item, bool $recoverOnRollback = false): int
    {
        $copies = MediaPublicCopy::query()->where('item_id', $item->id)->orderBy('id')->get();
        $this->removeWhere($copies, $recoverOnRollback);

        return $copies->count();
    }

    /** @param  list<int>  $itemIds */
    public function withdrawByItemIds(array $itemIds, bool $recoverOnRollback = false): void
    {
        if ($itemIds === []) {
            return;
        }
        $copies = MediaPublicCopy::query()->whereIn('item_id', $itemIds)->orderBy('id')->get();
        $this->removeWhere($copies, $recoverOnRollback);
    }

    public function isPublished(MediaItem $item): bool
    {
        return $item->current_version_id !== null
            && MediaPublicCopy::query()->where('version_id', $item->current_version_id)->where('preset', 'original')->exists();
    }

    /** @param  iterable<MediaPublicCopy>  $copies */
    public function removeWhere(iterable $copies, bool $recoverOnRollback = false): void
    {
        $disk = Storage::disk(MediaStorage::PUBLIC_DISK);
        $attempted = [];
        try {
            foreach ($copies as $copy) {
                $attempted[$copy->organization_id] = true;
                if ($disk->exists($copy->public_path)) {
                    if ($recoverOnRollback) {
                        app(PublicCopyRollback::class)->protect($copy, $disk);
                    }
                    if (! $disk->delete($copy->public_path)) {
                        throw new RuntimeException('Public media storage could not remove the published copy.');
                    }
                }
                $dir = dirname($copy->public_path);
                if ($disk->exists($dir) && $disk->files($dir) === []) {
                    if (! $disk->deleteDirectory($dir)) {
                        report(new RuntimeException('Could not remove an empty public media directory: '.$dir));
                    }
                }
                $copy->delete();
            }
        } finally {
            // A failed delete can follow earlier successful removals, including
            // callers of this lower-level method that bypass withdraw().
            foreach (array_keys($attempted) as $organizationId) {
                $this->slots->forget($organizationId);
            }
        }
    }

    private function renditionWidth(int $versionId, string $preset): ?int
    {
        $v = DB::table('media_renditions')->where('version_id', $versionId)->where('preset', $preset)->value('width_px');

        return $v === null ? null : (int) $v;
    }

    private function renditionHeight(int $versionId, string $preset): ?int
    {
        $v = DB::table('media_renditions')->where('version_id', $versionId)->where('preset', $preset)->value('height_px');

        return $v === null ? null : (int) $v;
    }
}
