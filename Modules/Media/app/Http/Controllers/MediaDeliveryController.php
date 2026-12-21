<?php

namespace Modules\Media\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Jobs\GenerateMediaRenditions;
use Modules\Media\Models\Asset;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaRendition;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Services\MediaStorage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authorized private delivery for originals and WebP renditions via short
 * signed URLs with ETag / 304 Not Modified and private cache headers.
 */
final class MediaDeliveryController
{
    public function rendition(Request $request, MediaStorage $storage, MediaItem $item, string $preset): Response
    {
        abort_unless($preset === 'svg' || array_key_exists($preset, GenerateMediaRenditions::PRESETS), 404);
        $this->authorizeItem($request, $item);

        if ($preset === 'svg') {
            $version = MediaVersion::query()->with('asset')->findOrFail($item->current_version_id);
            abort_unless($version->asset !== null && strtolower($version->asset->media_type) === 'image/svg+xml', 404);

            return $this->streamAsset($request, $storage, $version->asset, false);
        }

        $rendition = MediaRendition::query()
            ->where('organization_id', $item->organization_id)
            ->where('version_id', $item->current_version_id)
            ->where('preset', $preset)
            ->where('job_status', 'ready')
            ->with('asset')
            ->first();

        abort_unless($rendition instanceof MediaRendition && $rendition->asset !== null, 404);

        return $this->streamAsset($request, $storage, $rendition->asset, false);
    }

    public function preview(Request $request, MediaStorage $storage, MediaItem $item): Response
    {
        $this->authorizeItem($request, $item);

        $version = MediaVersion::query()->with('asset')->findOrFail($item->current_version_id);
        abort_unless($version->asset !== null, 404);

        // Prefer thumb_640 WebP for raster images so previews stay fast.
        if (in_array(strtolower($version->asset->media_type), ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) {
            $rendition = MediaRendition::query()
                ->where('organization_id', $item->organization_id)
                ->where('version_id', $version->id)
                ->where('preset', 'thumb_640')
                ->where('job_status', 'ready')
                ->with('asset')
                ->first();
            if ($rendition instanceof MediaRendition && $rendition->asset !== null) {
                return $this->streamAsset($request, $storage, $rendition->asset, false);
            }
        }

        return $this->streamAsset($request, $storage, $version->asset, false);
    }

    public function download(Request $request, MediaStorage $storage, MediaItem $item): Response
    {
        $this->authorizeItem($request, $item);

        $version = MediaVersion::query()->with('asset')->findOrFail($item->current_version_id);
        abort_unless($version->asset !== null, 404);

        return $this->streamAsset($request, $storage, $version->asset, true);
    }

    private function authorizeItem(Request $request, MediaItem $item): void
    {
        $library = MediaLibrary::query()->findOrFail($item->library_id);
        Gate::forUser($request->user())->authorize('view', $library);
        abort_if($item->trashed_at !== null || $item->current_version_id === null, 404);
    }

    private function streamAsset(Request $request, MediaStorage $storage, Asset $asset, bool $attachment): Response
    {
        $diskName = $storage->normalizeDisk($asset->disk);
        $disk = Storage::disk($diskName);
        abort_unless($disk->exists($asset->object_key), 404);

        $etag = '"'.($asset->sha256 !== '' ? $asset->sha256 : md5($asset->object_key.$asset->bytes)).'"';
        if ($request->header('If-None-Match') === $etag) {
            return response('', 304, [
                'ETag' => $etag,
                'Cache-Control' => 'private, max-age=300, must-revalidate',
            ]);
        }

        $safeName = str_replace(['"', "\r", "\n"], '', $asset->original_name ?: 'file');
        $mime = strtolower($asset->media_type ?: 'application/octet-stream');
        $isSvg = $mime === 'image/svg+xml';

        $headers = [
            'Content-Type' => $mime,
            'Content-Disposition' => ($attachment ? 'attachment' : 'inline').'; filename="'.$safeName.'"',
            'ETag' => $etag,
            'Cache-Control' => 'private, max-age=300, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($isSvg && ! $attachment) {
            $headers['Content-Security-Policy'] = "default-src 'none'; style-src 'unsafe-inline'; sandbox";
        }

        return response()->file($disk->path($asset->object_key), $headers);
    }
}
