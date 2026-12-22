<?php

namespace Modules\Media\Services;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Models\Asset;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaPublicCopy;
use Modules\Media\Models\MediaRendition;
use Modules\Media\Models\MediaVersion;
use RuntimeException;
use Throwable;

/**
 * Compensates a public unlink on rollback of an authorized trash/move.
 * Never copies private bytes unless they match what was already public.
 */
final class PublicCopyRollback
{
    public function __construct(private readonly MediaStorage $storage) {}

    public function protect(MediaPublicCopy $copy, FilesystemAdapter $public): void
    {
        if (DB::transactionLevel() === 0) {
            throw new RuntimeException('Protected public copy removal requires a database transaction.');
        }
        if (! $this->eligible($copy)) {
            // Stale/unauthorized public copies must not be reinstated by rollback.
            return;
        }
        if (config('filesystems.disks.local.driver') !== 'local' || config('filesystems.disks.public.driver') !== 'local') {
            throw new RuntimeException('Safe rollback of a public copy requires local media storage.');
        }
        $sourceAsset = $this->source($copy);
        if ($sourceAsset === null || $this->storage->normalizeDisk($sourceAsset->disk) !== MediaStorage::PRIVATE_DISK) {
            throw new RuntimeException('Cannot remove a published copy without a recoverable private source.');
        }
        $private = Storage::disk(MediaStorage::PRIVATE_DISK);
        $sha = strtolower((string) $sourceAsset->sha256);
        $size = $sourceAsset->bytes;
        if (preg_match('/^[a-f0-9]{64}$/', $sha) !== 1 || $size < 0
            || ! $this->matchesAsset($public, $copy->public_path, $size, $sha)
            || ! $this->matchesAsset($private, $sourceAsset->object_key, $size, $sha)) {
            throw new RuntimeException('Cannot remove a published copy that differs from its private source.');
        }

        DB::afterRollBack(function () use ($copy, $public, $private, $sourceAsset, $size, $sha): void {
            try {
                if (! $this->eligible($copy) || $public->exists($copy->public_path)) {
                    return;
                }
                $stream = $private->readStream($sourceAsset->object_key);
                if (! is_resource($stream)) {
                    throw new RuntimeException('Could not read the private recovery source.');
                }
                $attempted = false;
                try {
                    $hash = hash_init('sha256');
                    $streamSize = hash_update_stream($hash, $stream);
                    if ($streamSize !== $size || hash_final($hash) !== $sha || ! rewind($stream)) {
                        throw new RuntimeException('The private recovery source no longer matches the public copy.');
                    }
                    if ($public->fileExists($copy->public_path) || $public->directoryExists($copy->public_path)) {
                        return;
                    }
                    // Restore exactly the previously public bytes from the
                    // verified private stream, not from a second open().
                    $attempted = true;
                    if (! $public->writeStream($copy->public_path, $stream)
                        || ! $this->matchesAsset($public, $copy->public_path, $size, $sha)) {
                        throw new RuntimeException('Could not verify the restored public copy.');
                    }
                } catch (Throwable $error) {
                    if ($attempted) {
                        $this->discardIncompleteRestore($public, $copy->public_path);
                    }
                    throw $error;
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
            } catch (Throwable $error) {
                // Do not mask the original transaction failure. Keep the
                // publication row so media:doctor can retry this exact repair.
                report(new RuntimeException('Public copy rollback repair failed for '.$copy->public_path, 0, $error));
            }
        });
    }

    private function matchesAsset(FilesystemAdapter $disk, string $path, int $size, string $sha): bool
    {
        return $disk->size($path) === $size
            && $disk->checksum($path, ['checksum_algo' => 'sha256']) === $sha;
    }

    private function eligible(MediaPublicCopy $copy): bool
    {
        if (! MediaPublicCopy::query()->whereKey($copy->id)
            ->where('organization_id', $copy->organization_id)->where('library_id', $copy->library_id)
            ->where('item_id', $copy->item_id)->where('version_id', $copy->version_id)
            ->where('public_path', $copy->public_path)->where('preset', $copy->preset)->exists()) {
            return false;
        }

        $item = MediaItem::query()->where('organization_id', $copy->organization_id)->find($copy->item_id);
        $library = MediaLibrary::query()->where('organization_id', $copy->organization_id)->find($copy->library_id);

        return $item !== null && $library !== null && $library->allowsPublicCopies()
            && $item->trashed_at === null && $item->library_id === $copy->library_id
            && $item->current_version_id === $copy->version_id;
    }

    private function source(MediaPublicCopy $copy): ?Asset
    {
        if ($copy->preset === 'original') {
            $version = MediaVersion::query()->where('organization_id', $copy->organization_id)
                ->where('item_id', $copy->item_id)->with('asset')->find($copy->version_id);
            $asset = $version?->asset;
        } else {
            $rendition = MediaRendition::query()->where('organization_id', $copy->organization_id)
                ->where('version_id', $copy->version_id)->where('preset', $copy->preset)
                ->where('job_status', 'ready')->with('asset')->first();
            $asset = $rendition?->asset;
        }

        return $asset?->organization_id === $copy->organization_id ? $asset : null;
    }

    private function discardIncompleteRestore(FilesystemAdapter $disk, string $path): void
    {
        try {
            if ($disk->exists($path) && ! $disk->delete($path)) {
                report(new RuntimeException('Could not remove an incomplete rollback repair: '.$path));
            }
        } catch (Throwable $error) {
            report($error);
        }
    }
}
