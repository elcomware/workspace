<?php

namespace App\Contracts\Marketing;

use App\Contracts\Workspace\PriorityContext;
use App\Contracts\Workspace\Tally;

final class NullCampaignCalendar implements CampaignCalendar
{
    public function activeCampaigns(int $organizationId): Tally
    {
        return new Tally;
    }

    public function priorities(PriorityContext $context): array
    {
        return [];
    }
}
