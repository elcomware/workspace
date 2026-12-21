<?php

namespace App\Contracts\Sales;

/**
 * A proposal's latest revision, with its priced lines.
 */
final readonly class ProposalLetter
{
    /** @param  list<ProposalItem>  $items */
    public function __construct(
        public int $id,
        public int $accountId,
        public string $title,
        public string $reference,
        /** draft, shared, accepted, declined… */
        public string $status,
        public string $currency,
        /** Expiry date (Y-m-d). */
        public ?string $validUntil,
        public string $terms,
        public array $items = [],
    ) {}

    public function total(): float
    {
        return array_sum(array_map(static fn (ProposalItem $i): float => $i->quantity * $i->unitPrice, $this->items));
    }
}
