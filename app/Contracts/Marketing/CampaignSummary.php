<?php

namespace App\Contracts\Marketing;

final readonly class CampaignSummary
{
    public function __construct(
        public int $id,
        public string $name,
        public string $channel,
    ) {}
}
