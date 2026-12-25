<?php

namespace App\Contracts\Sales;

final class NullAcceptedOrderChoices implements AcceptedOrderChoices
{
    public function options(int $organizationId, string $search, ?int $sellerId = null, ?string $currency = null): array
    {
        return [];
    }

    public function byIds(int $organizationId, array $ids): array
    {
        return [];
    }
}
