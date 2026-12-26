<?php

namespace App\Contracts\Media;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullPublishedWebsiteImages::class)]
interface PublishedWebsiteImages
{
    /**
     * Current, clean, explicitly published website image references by version ID.
     *
     * @param  list<int>  $versionIds
     * @return array<int,array{id:int,asset_id:int,version_id:int,title:string,public_url:string,url:string}>
     */
    public function find(int $organizationId, array $versionIds): array;
}
