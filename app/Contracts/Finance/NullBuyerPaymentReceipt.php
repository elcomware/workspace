<?php

namespace App\Contracts\Finance;

use App\Models\Organization;
use App\Models\User;

final class NullBuyerPaymentReceipt implements BuyerPaymentReceipt
{
    public function read(Organization $organization, User $buyer, int $orderId): ?BuyerPaymentReceiptSnapshot
    {
        return null;
    }
}
