<?php

namespace App\Contracts\Media;

use Illuminate\Container\Attributes\Bind;
use Symfony\Component\HttpFoundation\Response;

/**
 * Files held by the media library. Modules keep an asset id in their own
 * column (logo_id, file_id, agreement_id, …), validate it here and read the
 * file's details here; they never query the media tables.
 * Implemented by the Media module.
 */
#[Bind(NullMediaAssets::class)]
interface MediaAssets
{
    /** True when the asset exists in the organisation. */
    public function exists(int $organizationId, int $assetId): bool;

    /**
     * Assets keyed by id; unknown ids are left out.
     *
     * @param  array<int, int|null>  $assetIds
     * @return array<int, MediaAsset>
     */
    public function find(int $organizationId, array $assetIds): array;

    /**
     * The organisation's most recently stored assets, newest first.
     *
     * @return list<MediaAsset>
     */
    public function recent(int $organizationId, int $limit = 50): array;

    /** Returns the public URL for a published website rendition, or null if private. */
    public function publicUrl(int $organizationId, int $assetId): ?string;

    public function availableForClient(int $organizationId, int $projectId, int $assetId): bool;

    public function download(int $organizationId, int $assetId): Response;

    /** Private original, browser-safe MIME only. Caller must authorize the specific asset. */
    public function playback(int $organizationId, int $assetId, ?string $range): Response;
}
