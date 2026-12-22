<?php

namespace App\Contracts\Media;

final readonly class PublishedWebsiteDocument
{
    public function __construct(
        public int $versionId,
        public int $assetId,
        public string $name,
        public string $mediaType,
        public string $sha256,
        #[\SensitiveParameter] public string $contents,
    ) {}
}
