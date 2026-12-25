<?php

namespace App\Contracts\Finance;

use Illuminate\Container\Attributes\Bind;

/** Finance-approved receiving capabilities, not an authorization to release payment instructions. */
#[Bind(NullReceivingInstructions::class)]
interface ReceivingInstructions
{
    public function find(int $organizationId, int $sellerId, string $currency, string $region, ReceivingMethod $method, string $on): ?ReceivingInstructionSnapshot;
}
