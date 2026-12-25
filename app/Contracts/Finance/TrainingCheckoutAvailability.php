<?php

namespace App\Contracts\Finance;

use App\Contracts\Catalogue\PurchaseSnapshot;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullTrainingCheckoutAvailability::class)]
interface TrainingCheckoutAvailability
{
    /** Current reviewed sandbox payment configuration for the exact published training purchase. */
    public function ready(PurchaseSnapshot $purchase): bool;
}
