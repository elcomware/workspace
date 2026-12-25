<?php

namespace App\Contracts\Commerce;

/** A checked private release's immutable metadata. Server-side only; never a download authorization. */
final readonly class DigitalRelease
{
    public function __construct(
        public int $id,
        public int $organizationId,
        public int $versionId,
        public int $assetId,
        public int $revision,
        public string $sha256,
        public int $bytes,
        public string $mediaType,
        public string $label,
    ) {}
}
