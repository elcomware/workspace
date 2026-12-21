<?php

namespace App\Contracts\Catalogue;

final readonly class OfferSummary
{
    public function __construct(
        public int $id,
        public string $name,
        public string $group,
        public ?string $groupStrategy,
    ) {}
}
