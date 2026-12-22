<?php

namespace App\Contracts\Sales;

final readonly class PublicEnquiryAttribution
{
    public function __construct(
        public string $language,
        public string $page,
        public ?string $sourcePage = null,
        public ?string $campaignCode = null,
        public ?string $utmSource = null,
        public ?string $utmMedium = null,
        public ?string $utmCampaign = null,
        public ?string $referrerOrigin = null,
        public ?string $sourceLanguage = null,
    ) {}
}
