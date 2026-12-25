<?php

namespace App\Contracts\Finance;

final class NullReceivingInstructions implements ReceivingInstructions
{
    public function find(int $organizationId, int $sellerId, string $currency, string $region, ReceivingMethod $method, string $on): ?ReceivingInstructionSnapshot
    {
        return null;
    }
}
