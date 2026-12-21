<?php

namespace App\Contracts\Marketing;

use Illuminate\Container\Attributes\Bind;

/**
 * Marketing campaigns that enquiries can be attributed to.
 * Implemented by the Marketing module.
 */
#[Bind(NullCampaignDirectory::class)]
interface CampaignDirectory
{
    /** @return list<CampaignSummary> Campaigns sorted by name. */
    public function forOrganization(int $organizationId): array;
}
