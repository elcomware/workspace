<?php

namespace App\Contracts\Finance;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullBuyerPaymentReceipt::class)]
interface BuyerPaymentReceipt
{
    public function read(Organization $organization, User $buyer, int $orderId): ?BuyerPaymentReceiptSnapshot;
}
