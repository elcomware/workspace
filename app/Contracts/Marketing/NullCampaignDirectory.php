<?php

namespace App\Contracts\Marketing;

final class NullCampaignDirectory implements CampaignDirectory
{
    public function forOrganization(int $organizationId): array
    {
        return [];
    }
}
