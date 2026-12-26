<?php

namespace Modules\Publishing\Services;

use App\Contracts\Media\PublishedWebsiteImages;

final class PublicImageProjection
{
    public function __construct(private readonly PublishedWebsiteImages $images) {}

    /**
     * @param  list<mixed>  $references
     * @return array<int,array{id:int,asset_id:int,version_id:int,title:string,public_url:string,url:string}>
     */
    public function resolve(int $organizationId, array $references): array
    {
        $versions = [];
        foreach ($references as $reference) {
            if (is_array($reference) && is_int($reference['version_id'] ?? null) && $reference['version_id'] > 0) {
                $versions[] = $reference['version_id'];
            }
        }

        return $this->images->find($organizationId, array_values(array_unique($versions)));
    }

    /**
     * @param  array<int,array{id:int,asset_id:int,version_id:int,title:string,public_url:string,url:string}>  $published
     * @return array{id:int,asset_id:int,version_id:int,title:string,public_url:string,url:string}|null
     */
    public function reference(mixed $saved, array $published): ?array
    {
        if (! is_array($saved) || ! is_int($saved['version_id'] ?? null)) {
            return null;
        }
        $image = $published[$saved['version_id']] ?? null;

        return $image !== null && ($saved['id'] ?? null) === $image['id'] && ($saved['asset_id'] ?? null) === $image['asset_id'] ? $image : null;
    }
}
