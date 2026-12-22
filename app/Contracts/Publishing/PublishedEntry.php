<?php

namespace App\Contracts\Publishing;

final readonly class PublishedEntry
{
    /** @param array<string,mixed> $published */
    public function __construct(
        public string $id,
        public string $kind,
        public string $updated,
        public array $published,
        private ?int $catalogueId = null,
    ) {}

    /** Internal only: never included in the public JSON entry. */
    public function catalogueId(): ?int
    {
        return $this->catalogueId;
    }
}
