<?php

namespace App\Contracts\Commerce;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullBuyerCheckout::class)]
interface BuyerCheckout
{
    /** Current exact selected buyer order, not a general invoice read. Unknown or unauthorized returns null. */
    public function read(Organization $organization, User $buyer, int $orderId): ?BuyerCheckoutStatus;

    /** Explicit buyer request for an existing eligible reviewed reservation. No provider I/O in HTTP. */
    public function start(Organization $organization, User $buyer, int $orderId): ?BuyerCheckoutStatus;

    /** Reauthorize one server-derived redirect; never return browser-provided destinations. */
    public function redirect(Organization $organization, User $buyer, int $orderId): ?BuyerCheckoutDestination;

    /** Explicit current buyer request for an authoritative read of a previously released session. */
    public function refresh(Organization $organization, User $buyer, int $orderId): bool;
}
