<?php

namespace App\Contracts\Sales;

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

    public function totalEnquiries(int $organizationId): int
    {
        return 0;
    }
}
