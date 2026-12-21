<?php

namespace App\Contracts\Delivery;

final class NullAcceptedScope implements AcceptedScope
{
    public function items(int $organizationId, int $contractId): array
    {
        return [];
    }
}
