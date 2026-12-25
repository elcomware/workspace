<?php

namespace App\Contracts\Publishing;

/** A genuinely navigable, enabled public homepage language for one site. */
final readonly class PublishedHomeLocale
{
    public function __construct(
        public string $tag,
        public string $label,
        public string $href,
    ) {}
}
