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

    /** Resolve only a currently eligible campaign in this organization; the code is not an access token. */
    public function resolvePublicCode(int $organizationId, string $code): ?int;
}
