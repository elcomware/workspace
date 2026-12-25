<?php

namespace App\Contracts\Finance;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullOrderSettlementAuthority::class)]
interface OrderSettlementAuthority
{
    /** Null includes missing, partial, ambiguous, reversed, disputed or unsupported verification. */
    public function find(int $organizationId, int $orderId): ?VerifiedOrderSettlementSnapshot;

    /** Caller-owned transaction; lock authoritative current reconciliation evidence and seller scope. */
    public function lock(int $organizationId, int $orderId): ?VerifiedOrderSettlementSnapshot;
}
