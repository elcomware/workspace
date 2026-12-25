<?php

namespace Modules\Finance\Services;

use App\Contracts\Commerce\DigitalRelease;
use Modules\Finance\Models\HostedCheckoutReservation;

/** Internal in-process candidate; never a buyer file or provider permit. */
final readonly class CheckoutFilePreparation
{
    public function __construct(public HostedCheckoutReservation $reservation, public ReviewedCheckoutDigitalOrder $reviewed, public DigitalRelease $release) {}
}
