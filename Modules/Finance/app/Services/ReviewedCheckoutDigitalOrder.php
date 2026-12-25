<?php

namespace Modules\Finance\Services;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\ReviewedEntitlementWindow;
use App\Contracts\Sales\AcceptedDigitalOrderSnapshot;

/** Internal current buyer-authorized exact digital facts, not an entitlement or byte proof. */
final readonly class ReviewedCheckoutDigitalOrder
{
    public function __construct(public AcceptedDigitalOrderSnapshot $accepted, public ReviewedEntitlementWindow $window, public FulfilmentKind $kind) {}
}
