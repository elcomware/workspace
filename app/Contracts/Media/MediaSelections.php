<?php

namespace App\Contracts\Media;

use App\Models\Membership;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullMediaSelections::class)]
interface MediaSelections
{
    /** @return array{id:int,version_id:int,asset_id:int,title:string,url:string,public_url:?string} */
    public function resolve(Membership $actor, string $space, int $itemId, bool $image = true): array;

    /** @param array<string,int> $versions Slot names mapped to verified version IDs. */
    public function sync(Membership $actor, string $type, int $id, string $group, array $versions): void;
}
