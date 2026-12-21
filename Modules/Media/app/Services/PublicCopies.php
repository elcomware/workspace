<?php

namespace Modules\Media\Services;

use App\Contracts\Media\MediaSlots;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Media\Models\Asset;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaPublicCopy;
use Modules\Media\Models\MediaRendition;
use Modules\Media\Models\MediaVersion;
use RuntimeException;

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

        // Copies of superseded versions go first.
        $this->removeWhere(MediaPublicCopy::query()->where('item_id', $item->id)->where('version_id', '!=', $version->id)->get());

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

        $written = [];
        foreach ($sources as $preset => $source) {
            $disk = Storage::disk($this->storage->normalizeDisk($source->disk));
            if (! $disk->exists($source->object_key)) {
                continue;
            }
            $ext = strtolower((string) pathinfo($source->object_key, PATHINFO_EXTENSION));
            $path = $this->storage->publicCopyKey($item->organization_id, $library->code, $ulid, $preset, $ext !== '' ? $ext : 'bin');
            $bytes = (string) $disk->get($source->object_key);
            Storage::disk(MediaStorage::PUBLIC_DISK)->put($path, $bytes);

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
                    'sha256' => hash('sha256', $bytes),
                ],
            );
            $written[$preset] = $path;
        }

        if (! isset($written['original'])) {
            throw new RuntimeException('The original file is missing from storage.');
        }

        $this->slots->forget($item->organization_id);

        return $written;
    }

    /** Removes every public copy of the item. Returns how many were removed. */
    public function withdraw(MediaItem $item): int
    {
        $copies = MediaPublicCopy::query()->where('item_id', $item->id)->get();
        $this->removeWhere($copies);
        if ($copies->isNotEmpty()) {
            $this->slots->forget($item->organization_id);
        }

        return $copies->count();
    }

    /** @param  list<int>  $itemIds */
    public function withdrawByItemIds(array $itemIds): void
    {
        if ($itemIds === []) {
            return;
        }
        $copies = MediaPublicCopy::query()->whereIn('item_id', $itemIds)->get();
        $this->removeWhere($copies);
        foreach ($copies->pluck('organization_id')->unique() as $orgId) {
            $this->slots->forget((int) $orgId);
        }
    }

    public function isPublished(MediaItem $item): bool
    {
        return $item->current_version_id !== null
            && MediaPublicCopy::query()->where('version_id', $item->current_version_id)->where('preset', 'original')->exists();
    }

    /** @param  iterable<MediaPublicCopy>  $copies */
    public function removeWhere(iterable $copies): void
    {
        $disk = Storage::disk(MediaStorage::PUBLIC_DISK);
        foreach ($copies as $copy) {
            if ($disk->exists($copy->public_path)) {
                $disk->delete($copy->public_path);
            }
            $dir = dirname($copy->public_path);
            if ($disk->exists($dir) && $disk->files($dir) === []) {
                $disk->deleteDirectory($dir);
            }
            $copy->delete();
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
