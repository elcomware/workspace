<?php

namespace App\Contracts\Sales;

use Illuminate\Database\Query\Builder;

final class NullCampaignAttribution implements CampaignAttribution
{
    public function isAvailable(): bool
    {
        return false;
    }

    public function byCampaign(int $organizationId): array
    {
        return [];
    }

    public function signedByCampaign(int $organizationId): array
    {
        return [];
    }

    public function proposalEnquiriesByCampaign(int $organizationId): array
    {
        return [];
    }

    public function signedCampaignContracts(int $organizationId): ?Builder
    {
        return null;
    }

    public function totalEnquiries(int $organizationId): int
    {
        return 0;
    }
}
