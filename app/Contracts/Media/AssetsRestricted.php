<?php

namespace App\Contracts\Media;

/** Synchronous notice to withdraw existing external access before a private move commits. */
final readonly class AssetsRestricted
{
    /** @param list<int> $assetIds */
    public function __construct(public int $organizationId, public array $assetIds) {}
}
