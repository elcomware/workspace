<?php

namespace App\Contracts\Publishing;

final readonly class PublishedPage
{
    /** @param list<array<string, mixed>> $blocks */
    public function __construct(public string $title, public ?string $description, public array $blocks) {}
}
