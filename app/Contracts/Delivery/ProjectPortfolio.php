<?php

namespace App\Contracts\Delivery;

use Illuminate\Container\Attributes\Bind;
use Illuminate\Database\Query\Builder;

/**
 * Projects of an organisation with their client and task progress, for
 * billing, reports and dashboards. Implemented by the Delivery module.
 */
#[Bind(NullProjectPortfolio::class)]
interface ProjectPortfolio
{
    /**
     * Distinct projects joined to a signed scope by organization, account and contract.
     *
     * @param  Builder  $signedContracts  Internal relation with organization_id, account_id, contract_id and campaign_id.
     * @return array<int, int>|null Campaign id to count; null when Delivery is unavailable.
     */
    public function signedCampaignProjectCounts(int $organizationId, Builder $signedContracts): ?array;

    /** @return list<ProjectSummary> Projects sorted by name. */
    public function projects(int $organizationId): array;

    /**
     * Task counts per board status, in board order ("Backlog" => 3, "Done" => 2…).
     *
     * @return array<string, int>
     */
    public function taskStatusCounts(int $organizationId): array;
}
