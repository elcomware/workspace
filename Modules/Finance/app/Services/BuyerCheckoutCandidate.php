<?php

namespace Modules\Finance\Services;

use App\Contracts\Commerce\CheckoutContext;
use App\Contracts\Commerce\HostedCheckoutBrowserDestination;
use Modules\Finance\Models\HostedCheckoutReservation;

/** Internal candidate, not a provider permit. */
final readonly class BuyerCheckoutCandidate
{
    /** @param array{receivable_entry_id:int,receivable_line_id:int,clearing_policy_id:int,clearing_policy_version:int,clearing_approval_id:int,checked_at:string} $finance */
    public function __construct(public HostedCheckoutReservation $reservation, public HostedCheckoutBrowserDestination $provider, public CheckoutContext $context, public array $finance) {}
}
