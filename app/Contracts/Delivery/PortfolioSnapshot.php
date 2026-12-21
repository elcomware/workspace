<?php

namespace App\Contracts\Delivery;

use App\Contracts\Workspace\PrioritySource;
use Illuminate\Container\Attributes\Bind;

/**
 * Read model of project delivery for dashboards, "My work" and reports.
 *
 * `portfolio()` returns all projects with their board lanes and all tasks
 * (status, points, priority, dates, assignee). As a priority source it lists
 * open tasks (the member's own, or all with `delivery.manage`), active
 * projects and deliverables awaiting client review.
 * Implemented by the Delivery module.
 */
#[Bind(NullPortfolioSnapshot::class)]
interface PortfolioSnapshot extends PrioritySource
{
    public function portfolio(int $organizationId): Portfolio;
}
