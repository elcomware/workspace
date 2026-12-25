<?php

namespace App\Contracts\Learning;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullVerifiedTrainingCheckoutConsents::class)]
interface VerifiedTrainingCheckoutConsents
{
    /** Caller-owned transaction; only the current authenticated buyer's accepted and still-current consent. */
    /** Caller-owned transaction after the exact canonical accepted order exists. */
    public function markConsumed(Organization $organization, User $buyer, string $intentId, int $orderId, string $digest): bool;

    /** Current identity and immutable consumed order proof, no re-pricing or new consent. Caller owns transaction. */
    public function consumed(Organization $organization, User $buyer, int $orderId): ?ConsumedTrainingCheckoutConsent;

    /** Bounded private consumed-intent witnesses for Sales to cross-check against canonical orders.
     * @param  list<int>  $orderIds
     * @return list<ConsumedTrainingCheckoutConsent>
     */
    public function consumedForOrders(Organization $organization, User $buyer, array $orderIds): array;

    public function lock(Organization $organization, User $buyer, string $intentId): ?VerifiedTrainingCheckoutConsent;
}
