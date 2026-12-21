<?php

namespace App\Contracts\Sales;

use Illuminate\Container\Attributes\Bind;

/**
 * Sales opportunities with their stage, owner and latest proposal, so the
 * ecosystem's client journey can follow each one. Projects match by account.
 * Implemented by the Sales module.
 */
#[Bind(NullDealJourneys::class)]
interface DealJourneys
{
    /** @return list<Deal> Newest first. */
    public function deals(int $organizationId): array;
}
