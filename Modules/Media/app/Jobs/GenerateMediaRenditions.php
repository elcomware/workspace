<?php

namespace Modules\Media\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToWriteFile;
use Modules\Media\Models\Asset;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaRendition;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Services\MediaStorage;

/**
 * Generates responsive WebP renditions (160, 320, 640, 1024) on the
 * private disk without altering the original asset. Idempotent per version+preset.
 */
final class GenerateMediaRenditions implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** @var array<string, int> */
    public const array PRESETS = [
        'thumb_160' => 160,
        'thumb_320' => 320,
        'thumb_640' => 640,
        'web_1024' => 1024,
    ];

    public int $tries = 3;

    // Keep the job timeout below the queue's default 90-second reservation.
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [10, 30];

    public function __construct(public int $versionId) {}

    public function handle(MediaStorage $storage): void
    {
        $version = MediaVersion::query()->with(['asset', 'item'])->find($this->versionId);
        if (! $version instanceof MediaVersion || $version->asset === null || $version->item === null) {
            return;
        }

        $asset = $version->asset;
        $mime = strtolower((string) $asset->media_type);
        if (! in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            return;
        }

        $diskName = $storage->normalizeDisk($asset->disk);
        $disk = Storage::disk($diskName);
        if (! $disk->exists($asset->object_key)) {
            return;
        }

        $raw = $disk->get($asset->object_key);
        if ($raw === null || $raw === '' || ! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            return;
        }

        $source = @imagecreatefromstring($raw);
        if ($source === false) {
            return;
        }

        $srcW = imagesx($source);
        $srcH = imagesy($source);

        // Use decoded dimensions for rendition eligibility, including corrected imports.
        if ($version->width_px !== $srcW || $version->height_px !== $srcH) {
            $version->forceFill(['width_px' => $srcW, 'height_px' => $srcH])->save();
        }

        $item = $version->item;
        $library = MediaLibrary::query()->find($item->library_id);
        $spaceKey = $library instanceof MediaLibrary ? $library->code : 'shared';
        $ulid = is_string($asset->ulid) && $asset->ulid !== '' ? $asset->ulid : (string) Str::ulid();
        if ($asset->ulid !== $ulid) {
            $asset->forceFill(['ulid' => $ulid])->save();
        }

        $created = $version->created_at ?? now();
        $yyyy = $created->format('Y');
        $mm = $created->format('m');
        $privateDisk = Storage::disk(MediaStorage::PRIVATE_DISK);

        foreach (self::PRESETS as $preset => $maxWidth) {
            $existing = MediaRendition::query()
                ->where('organization_id', $version->organization_id)
                ->where('version_id', $version->id)
                ->where('preset', $preset)
                ->with('asset')
                ->first();

            if ($existing instanceof MediaRendition
                && $existing->job_status === 'ready'
                && $existing->asset !== null
                && Storage::disk($storage->normalizeDisk($existing->asset->disk))->exists($existing->asset->object_key)) {
                continue;
            }

            // A 1024 step only makes sense for images wider than 1024; smaller ones are served as the original.
            if ($preset === 'web_1024' && $srcW <= 1024) {
                continue;
            }
            $targetW = min($srcW, $maxWidth);
            $targetH = max(1, (int) round(($srcH / $srcW) * $targetW));

            $canvas = imagecreatetruecolor($targetW, $targetH);
            if ($canvas === false) {
                continue;
            }
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            if ($transparent !== false) {
                imagefilledrectangle($canvas, 0, 0, $targetW, $targetH, $transparent);
            }
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetW, $targetH, $srcW, $srcH);

            ob_start();
            $ok = imagewebp($canvas, null, 80);
            $webpBytes = (string) ob_get_clean();
            unset($canvas);

            if (! $ok || $webpBytes === '') {
                continue;
            }

            $key = $storage->renditionKey($version->organization_id, $spaceKey, $ulid, $preset, $yyyy, $mm);
            // Disks configured with throw=false report failed writes as false.
            // Do not register an asset or mark a preset ready until its bytes
            // have been accepted. A retry skips any completed earlier presets.
            if (! $privateDisk->put($key, $webpBytes)) {
                throw UnableToWriteFile::atLocation($key, 'Rendition storage rejected the write');
            }

            if ($existing instanceof MediaRendition && $existing->asset !== null) {
                $existing->asset->forceFill([
                    'disk' => MediaStorage::PRIVATE_DISK,
                    'object_key' => $key,
                    'ulid' => $ulid,
                    'bytes' => strlen($webpBytes),
                    'sha256' => hash('sha256', $webpBytes),
                    'media_type' => 'image/webp',
                    'scan_status' => 'clean',
                ])->save();
                $existing->forceFill([
                    'job_status' => 'ready',
                    'width_px' => $targetW,
                    'height_px' => $targetH,
                    'generated_at' => now(),
                ])->save();
            } else {
                $renditionAsset = Asset::create([
                    'organization_id' => $version->organization_id,
                    'disk' => MediaStorage::PRIVATE_DISK,
                    'object_key' => $key,
                    'ulid' => $ulid,
                    'original_name' => $preset.'.webp',
                    'media_type' => 'image/webp',
                    'bytes' => strlen($webpBytes),
                    'sha256' => hash('sha256', $webpBytes),
                    'scan_status' => 'clean',
                    'uploaded_by' => $asset->uploaded_by,
                ]);

                MediaRendition::create([
                    'organization_id' => $version->organization_id,
                    'version_id' => $version->id,
                    'asset_id' => $renditionAsset->id,
                    'preset' => $preset,
                    'job_status' => 'ready',
                    'width_px' => $targetW,
                    'height_px' => $targetH,
                    'generated_at' => now(),
                ]);
            }
        }

        unset($source);

        if ($item instanceof MediaItem && $item->status === 'processing' && $asset->scan_status === 'clean') {
            $item->forceFill(['status' => 'ready'])->save();
        }
    }
}
