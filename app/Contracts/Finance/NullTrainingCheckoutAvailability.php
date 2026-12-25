<?php

namespace App\Contracts\Finance;

use App\Contracts\Catalogue\PurchaseSnapshot;

final class NullTrainingCheckoutAvailability implements TrainingCheckoutAvailability
{
    public function ready(PurchaseSnapshot $purchase): bool
    {
        return false;
    }
}
