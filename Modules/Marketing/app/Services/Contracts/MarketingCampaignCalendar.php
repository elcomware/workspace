<?php

namespace Modules\Marketing\Services\Contracts;

use App\Contracts\Marketing\CampaignCalendar;
use App\Contracts\Workspace\PriorityContext;
use App\Contracts\Workspace\PriorityItem;
use App\Contracts\Workspace\Tally;
use Illuminate\Support\Facades\DB;

/** Marketing's implementation of the core campaign read model. */
final class MarketingCampaignCalendar implements CampaignCalendar
{
    public function activeCampaigns(int $organizationId): Tally
    {
        $campaigns = DB::table('campaigns')->where('organization_id', $organizationId);
        $today = now()->toDateString();

        return new Tally(
            (clone $campaigns)->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>=', $today))->count(),
            (clone $campaigns)->count(),
        );
    }

    public function priorities(PriorityContext $context): array
    {
        if (! $context->can('marketing.manage')) {
            return [];
        }

        return array_values(DB::table('campaigns')
            ->where('organization_id', $context->organizationId)
            ->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>=', $context->today))
            ->get(['id', 'name', 'channel', 'owner_id', 'starts', 'ends'])
            ->map(fn (object $c) => new PriorityItem(
                key: 'campaign-'.$c->id,
                group: 'Campaigns',
                icon: 'Megaphone',
                title: (string) $c->name,
                detail: implode(' · ', [ucfirst((string) $c->channel), $c->starts !== null && substr((string) $c->starts, 0, 10) > $context->today ? 'Ready' : 'Running']),
                href: $context->url('marketing'),
                date: $c->ends !== null ? substr((string) $c->ends, 0, 10) : null,
                ownerMemberId: $c->owner_id !== null ? (int) $c->owner_id : null,
                review: $c->starts !== null && substr((string) $c->starts, 0, 10) > $context->today,
            ))->all());
    }
}
