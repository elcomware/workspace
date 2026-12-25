<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullVerifiedCommerceIntents::class)]
interface VerifiedCommerceIntents
{
    /** Caller-owned transaction; current identity and consent only. Sales must revalidate current prepared offer. */
    public function lock(Organization $organization, User $buyer, string $intentId): ?VerifiedCommerceIntent;

    /** Caller-owned transaction after actual accepted digital order exists; false requires caller rollback. */
    public function markConsumed(Organization $organization, User $buyer, string $intentId, int $orderId, string $snapshotDigest): bool;
}
