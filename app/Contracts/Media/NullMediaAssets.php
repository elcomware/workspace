<?php

namespace App\Contracts\Media;

use Symfony\Component\HttpFoundation\Response;

final class NullMediaAssets implements MediaAssets
{
    public function exists(int $organizationId, int $assetId): bool
    {
        return false;
    }

    public function find(int $organizationId, array $assetIds): array
    {
        return [];
    }

    public function recent(int $organizationId, int $limit = 50): array
    {
        return [];
    }

    public function publicUrl(int $organizationId, int $assetId): ?string
    {
        return null;
    }

    public function availableForClient(int $organizationId, int $projectId, int $assetId): bool
    {
        return false;
    }

    public function download(int $organizationId, int $assetId): Response
    {
        abort(404);
    }

    public function playback(int $organizationId, int $assetId, ?string $range): Response
    {
        abort(404);
    }
}
