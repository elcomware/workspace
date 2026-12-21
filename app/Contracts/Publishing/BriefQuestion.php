<?php

namespace App\Contracts\Publishing;

final readonly class BriefQuestion
{
    public function __construct(
        public int $id,
        public string $prompt,
        public string $kind,
    ) {}
}
