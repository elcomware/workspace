<?php

namespace App\Contracts\Sales;

use Illuminate\Container\Attributes\Bind;
use Illuminate\Database\Query\Builder;

/**
 * How many enquiries each campaign brought in, and how many became opportunities.
 * Implemented by the Sales module.
 */
#[Bind(NullCampaignAttribution::class)]
interface CampaignAttribution
{
    /** True when Sales is installed and can provide authoritative counts. */
    public function isAvailable(): bool;

    /** @return array<int, CampaignResult> Keyed by campaign id; campaigns without enquiries are omitted. */
    public function byCampaign(int $organizationId): array;

    /** @return array<int,list<array{currency:string,contracts:int,value:?string}>> Signed proposal value before tax, not revenue. */
    public function signedByCampaign(int $organizationId): array;

    /** @return array<int,int> Enquiries with a linked proposal, including drafts, counted once per campaign. */
    public function proposalEnquiriesByCampaign(int $organizationId): array;

    /**
     * Internal signed relation with organization_id, account_id, contract_id and campaign_id only.
     * Kept lazy so a consumer can join and aggregate without materialising contract identifiers.
     */
    public function signedCampaignContracts(int $organizationId): ?Builder;

    public function totalEnquiries(int $organizationId): int;
}
