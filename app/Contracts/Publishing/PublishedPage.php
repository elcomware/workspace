<?php

namespace App\Contracts\Publishing;

final readonly class PublishedPage
{
    /**
     * @param  list<array<string, mixed>>  $blocks
     * @param  list<string>  $publishedLanguages  Enabled languages currently published for this route.
     */
    public function __construct(public string $title, public ?string $description, public array $blocks, private array $publishedLanguages = []) {}

    /** @return list<string> */
    public function publishedLanguages(): array
    {
        return $this->publishedLanguages;
    }
}
