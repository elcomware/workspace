<?php

namespace App\Contracts\Sales;

use App\Contracts\Workspace\Tally;

/**
 * Headline figures of an organisation's sales pipeline.
 */
final readonly class Pipeline
{
    public function __construct(
        /** Enquiries still being worked, of all enquiries. */
        public Tally $openLeads = new Tally,
        /** Enquiries that became won business, of all enquiries. */
        public Tally $wonLeads = new Tally,
        /** Proposals shared with the client and awaiting their decision, of all proposals. */
        public Tally $proposalsAwaitingDecision = new Tally,
    ) {}

    /** Share of enquiries won, as a whole percentage. */
    public function enquiriesWonRatio(): int
    {
        return $this->wonLeads->ratio();
    }
}
