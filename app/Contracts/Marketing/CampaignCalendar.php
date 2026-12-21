<?php

namespace App\Contracts\Marketing;

use App\Contracts\Workspace\PrioritySource;
use App\Contracts\Workspace\Tally;
use Illuminate\Container\Attributes\Bind;

/**
 * Marketing campaigns. `activeCampaigns()` counts campaigns that have not
 * ended of all campaigns. As a priority source it lists running campaigns by
 * end date to members holding `marketing.manage`.
 * Implemented by the Marketing module.
 */
#[Bind(NullCampaignCalendar::class)]
interface CampaignCalendar extends PrioritySource
{
    public function activeCampaigns(int $organizationId): Tally;
}
