<?php

namespace App\Contracts\Sales;

/**
 * A project brief written by a visitor of the public website.
 */
final readonly class PublicEnquiry
{
    /**
     * @param  array<string, string>  $details  Labelled answers from the brief form (service, timing, budget, ...).
     */
    public function __construct(
        public string $sender,
        public string $email,
        public string $needs,
        public array $details = [],
    ) {}
}
