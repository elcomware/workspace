<?php

namespace App\Contracts\Publishing;

final readonly class PublishedEntry
{
    /** @param array<string,mixed> $published
     * @param  array<string,string>|null  $paths
     * @param  array<string,array<string,mixed>>  $socialMediaByLanguage
     */
    public function __construct(
        public string $id,
        public string $kind,
        public string $updated,
        public array $published,
        private ?int $catalogueId = null,
        public ?array $paths = null,
        private array $socialMediaByLanguage = [],
    ) {}

    /** @return array<string,array<string,mixed>> */
    public function socialMediaByLanguage(): array
    {
        return $this->socialMediaByLanguage;
    }

    /** Internal only: never included in the public JSON entry. */
    public function catalogueId(): ?int
    {
        return $this->catalogueId;
    }
}
