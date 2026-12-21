<?php

namespace Modules\Marketing\Services\Contracts;

use App\Contracts\Marketing\CampaignDirectory;
use App\Contracts\Marketing\CampaignSummary;
use Modules\Marketing\Models\Campaign;

final class MarketingCampaignDirectory implements CampaignDirectory
{
    public function forOrganization(int $organizationId): array
    {
        return array_values(Campaign::query()
            ->where('organization_id', $organizationId)
            ->orderBy('name')
            ->get(['id', 'name', 'channel'])
            ->map(static fn (Campaign $c): CampaignSummary => new CampaignSummary($c->id, $c->name, $c->channel))
            ->all());
    }
}
