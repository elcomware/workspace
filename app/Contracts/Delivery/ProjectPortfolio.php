<?php

namespace App\Contracts\Delivery;

use Illuminate\Container\Attributes\Bind;

/**
 * Projects of an organisation with their client and task progress, for
 * billing, reports and dashboards. Implemented by the Delivery module.
 */
#[Bind(NullProjectPortfolio::class)]
interface ProjectPortfolio
{
    /** @return list<ProjectSummary> Projects sorted by name. */
    public function projects(int $organizationId): array;

    /**
     * Task counts per board status, in board order ("Backlog" => 3, "Done" => 2…).
     *
     * @return array<string, int>
     */
    public function taskStatusCounts(int $organizationId): array;
}
