<?php

namespace App\Contracts\Sales;

/**
 * One sales opportunity as other modules may follow it through the client
 * journey (enquiry → discovery → proposal → delivery).
 */
final readonly class Deal
{
    public function __construct(
        public int $id,
        public int $accountId,
        /** Client organisation name. */
        public string $account,
        public string $title,
        /** Main contact's name, when known. */
        public ?string $contact,
        /** "Website enquiry" when it came from a public form, otherwise "Direct". */
        public string $source,
        /** Pipeline stage name. */
        public string $stage,
        public string $needs,
        public ?int $ownerMemberId,
        public float $forecast,
        public string $currency,
        /** Expected close date (Y-m-d). */
        public ?string $expectedClose,
        /** Creation date (Y-m-d). */
        public string $created,
        /** Latest proposal of the deal ({@see ClientCorrespondence::proposals()}), when any. */
        public ?int $proposalId,
    ) {}
}
