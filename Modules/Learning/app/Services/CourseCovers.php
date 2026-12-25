<?php

namespace Modules\Learning\Services;

use App\Contracts\Media\MediaAsset;
use App\Contracts\Media\MediaAssets;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\LearningOffering;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class CourseCovers
{
    public function __construct(private MediaAssets $media, private LearnerAccess $access) {}

    public static function valid(?MediaAsset $asset): bool
    {
        return $asset !== null && $asset->scanStatus === 'clean' && $asset->publicUrl === null && in_array($asset->mediaType, ['image/jpeg', 'image/png', 'image/webp'], true) && $asset->bytes <= 8 * 1024 * 1024;
    }

    public function staff(int $organizationId, int $releaseId, int $nodeId, string $locale, Closure $authorized): ?Response
    {
        $assetId = DB::table('learning_release_covers')->where('organization_id', $organizationId)->where('release_id', $releaseId)->where('node_id', $nodeId)->where('locale', $locale)->value('asset_id');

        return $assetId === null ? null : $this->image($organizationId, (int) $assetId, $authorized);
    }

    public function learner(User $user, int $grantId, ?string $locale = null): ?Response
    {
        $grant = $this->access->active($user, $grantId);
        if ($grant === null) {
            return null;
        }
        $offering = LearningOffering::query()->where('organization_id', $grant->organization_id)->whereKey($grant->offering_id)->first();
        if ($offering === null || $offering->release_id !== $grant->release_id) {
            return null;
        }

        return $this->staff($grant->organization_id, $grant->release_id, $offering->course_node_id, $locale ?? $offering->locale, fn () => $this->access->active($user, $grantId)?->release_id === $grant->release_id);
    }

    private function image(int $organizationId, int $assetId, Closure $authorized): ?Response
    {
        $asset = $this->media->find($organizationId, [$assetId])[$assetId] ?? null;
        if (! self::valid($asset) || $asset === null) {
            return null;
        }
        $response = $this->media->download($organizationId, $assetId);
        if (! $response instanceof StreamedResponse) {
            return null;
        }
        $response->headers->add(['Content-Type' => $asset->mediaType, 'Content-Disposition' => 'inline', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer']);
        $stream = $response->getCallback();
        $response->setCallback(function () use ($organizationId, $assetId, $authorized, $stream): void {
            if ($authorized() && self::valid($this->media->find($organizationId, [$assetId])[$assetId] ?? null) && $stream !== null) {
                $stream();
            }
        });

        return $response;
    }
}
