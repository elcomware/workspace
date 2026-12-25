<?php

namespace Modules\Finance\Services;

use App\Contracts\Commerce\CheckoutBuyerWitness;
use App\Contracts\Finance\OrderAccessHoldSnapshot;
use App\Contracts\Finance\OrderBillingSnapshot;
use App\Contracts\Sales\AcceptedOrderSnapshot;

/** Internal current order facts under seller lock. */
final readonly class BuyerCheckoutFacts
{
    public function __construct(public CheckoutBuyerWitness $witness, public AcceptedOrderSnapshot $order, public ?OrderBillingSnapshot $billing, public ?OrderAccessHoldSnapshot $holds) {}
}
