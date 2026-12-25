<?php

namespace Modules\Learning\Services;

use App\Contracts\Media\MediaAsset;
use App\Contracts\Media\MediaAssets;
use App\Contracts\Media\PlayableMedia;
use App\Models\Organization;
use Closure;
use Modules\Learning\Models\CurriculumTranslation;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class AuthorResourcePreview
{
    public function __construct(private MediaAssets $media) {}

    /** @return list<array{index:int,title:string,kind:string,url:string}> */
    public function list(Organization $org, ?CurriculumTranslation $translation): array
    {
        if ($translation === null) {
            return [];
        }
        $rows = $translation->content['native_resources'] ?? [];
        $assets = $rows === [] ? [] : $this->media->find($org->id, array_column($rows, 'asset_id'));
        $result = [];
        foreach ($rows as $i => $row) {
            $kind = $this->kind($assets[$row['asset_id']] ?? null);
            if ($kind !== null) {
                $result[] = ['index' => $i, 'title' => $row['title'], 'kind' => $kind, 'url' => '/work/'.$org->slug.'/learning/nodes/'.$translation->node_id.'/resources/'.$i.'/preview?locale='.rawurlencode($translation->locale).'&revision='.$translation->revision];
            }
        }

        return $result;
    }

    public function preview(int $organizationId, int $node, string $locale, int $revision, int $index, ?string $range, Closure $authorized): ?Response
    {
        $translation = CurriculumTranslation::query()->where('organization_id', $organizationId)->where('node_id', $node)->where('locale', $locale)->where('revision', $revision)->first();
        $row = $translation?->content['native_resources'][$index] ?? null;
        if ($row === null || ! $authorized()) {
            return null;
        }
        $id = (int) $row['asset_id'];
        $asset = $this->media->find($organizationId, [$id])[$id] ?? null;
        $kind = $this->kind($asset);
        if ($kind === null || $asset === null) {
            return null;
        }
        $response = $kind === 'image' ? $this->media->download($organizationId, $id) : $this->media->playback($organizationId, $id, $range);
        if ($kind === 'image') {
            $response->headers->add(['Content-Type' => $asset->mediaType, 'Content-Disposition' => 'inline']);
        }
        $response->headers->add(['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer']);
        if ($response instanceof StreamedResponse) {
            $stream = $response->getCallback();
            $response->setCallback(function () use ($organizationId, $node, $locale, $revision, $id, $index, $authorized, $stream): void {
                if ($stream !== null && $this->stillAllowed($organizationId, $node, $locale, $revision, $index, $id, $authorized)) {
                    $stream();
                }
            });
        }

        return $response;
    }

    private function stillAllowed(int $organizationId, int $node, string $locale, int $revision, int $index, int $id, Closure $authorized): bool
    {
        $translation = CurriculumTranslation::query()->where('organization_id', $organizationId)->where('node_id', $node)->where('locale', $locale)->where('revision', $revision)->first();

        return $authorized() && (int) ($translation?->content['native_resources'][$index]['asset_id'] ?? 0) === $id && $this->kind($this->media->find($organizationId, [$id])[$id] ?? null) !== null;
    }

    private function kind(?MediaAsset $asset): ?string
    {
        if ($asset === null || $asset->scanStatus !== 'clean' || $asset->publicUrl !== null) {
            return null;
        }

        return CourseCovers::valid($asset) ? 'image' : PlayableMedia::kind($asset->mediaType);
    }
}
