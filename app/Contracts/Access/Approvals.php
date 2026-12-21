<?php

namespace App\Contracts\Access;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Container\Attributes\Bind;

/**
 * The organisation's approval requests. A module that needs sign-off (pay
 * runs, leave, purchase orders, change requests, proposals, page reviews)
 * opens a request, stores the returned id in its own `approval_id` column,
 * and later reads the request's status: "pending", "approved" or "rejected".
 * Implemented by the Access module, which runs the approval steps.
 */
#[Bind(NullApprovals::class)]
interface Approvals
{
    /** Open a pending approval request and return its id. */
    public function open(Organization $organization, Membership $requester, string $subject): int;

    /**
     * Statuses keyed by approval id; ids that don't exist in the organisation are left out.
     *
     * @param  array<int, int|null>  $approvalIds
     * @return array<int, string>
     */
    public function statuses(int $organizationId, array $approvalIds): array;

    /** True when the approval exists in the organisation. */
    public function exists(int $organizationId, int $approvalId): bool;
}
