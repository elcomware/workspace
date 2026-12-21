<?php

namespace App\Contracts\Sales;

final class NullDealJourneys implements DealJourneys
{
    public function deals(int $organizationId): array
    {
        return [];
    }
}
