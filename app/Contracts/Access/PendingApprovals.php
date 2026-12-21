<?php

namespace App\Contracts\Access;

use App\Contracts\Workspace\PrioritySource;
use App\Contracts\Workspace\Tally;
use Illuminate\Container\Attributes\Bind;

/**
 * Approval requests waiting for a decision (pay runs, purchase orders, leave,
 * proposals above a threshold…).
 *
 * `awaiting()` counts the pending steps assigned to one member against all
 * pending requests of the organisation. As a priority source it lists the
 * member's own pending decisions as "Approvals" awaiting review.
 * Implemented by the Access module.
 */
#[Bind(NullPendingApprovals::class)]
interface PendingApprovals extends PrioritySource
{
    public function awaiting(int $organizationId, ?int $memberId): Tally;
}
