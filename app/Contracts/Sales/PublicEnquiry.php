<?php

namespace App\Contracts\Sales;

/**
 * A project brief written by a visitor of the public website.
 */
final readonly class PublicEnquiry
{
    /**
     * @param  array<string, string>  $details  Labelled answers from the brief form (service, timing, budget, ...).
     * @param  list<string>  $offerIds  Public Catalogue codes, not internal identifiers.
     */
    public function __construct(
        public string $sender,
        public string $email,
        public string $needs,
        public array $details = [],
        public ?string $organisation = null,
        public ?string $phone = null,
        public string $channel = 'email',
        public ?PublicEnquiryAttribution $attribution = null,
        public array $offerIds = [],
        public ?string $requestId = null,
        public ?FixedRequestReference $fixedRequest = null,
    ) {}
}
