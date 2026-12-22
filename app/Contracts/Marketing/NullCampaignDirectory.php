<?php

namespace App\Contracts\Marketing;

final class NullCampaignDirectory implements CampaignDirectory
{
    public function forOrganization(int $organizationId): array
    {
        return [];
    }

    public function resolvePublicCode(int $organizationId, string $code): ?int
    {
        return null;
    }
}
