<?php

namespace App\Contracts\Sales;

final readonly class CampaignResult
{
    public function __construct(
        public int $campaignId,
        public int $enquiries,
        public int $converted,
    ) {}
}
