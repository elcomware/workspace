<?php

namespace App\Contracts\Publishing;

final readonly class PublishedEntry
{
    /** @param array<string,mixed> $published */
    public function __construct(public string $id, public string $kind, public string $updated, public array $published) {}
}
