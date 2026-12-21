<?php

namespace App\Contracts\Delivery;

use App\Contracts\Sales\ProposalItem;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullAcceptedScope::class)]
interface AcceptedScope
{
    /** @return list<ProposalItem> */
    public function items(int $organizationId, int $contractId): array;
}
