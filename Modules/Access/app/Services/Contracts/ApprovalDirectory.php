<?php

namespace Modules\Access\Services\Contracts;

use App\Contracts\Access\Approvals;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Access\Models\ApprovalRequest;

final class ApprovalDirectory implements Approvals
{
    public function open(Organization $organization, Membership $requester, string $subject): int
    {
        return ApprovalRequest::create([
            'organization_id' => $organization->id,
            'subject' => $subject,
            'requested_by' => $requester->id,
            'requested_at' => now(),
            'status' => 'pending',
        ])->id;
    }

    public function statuses(int $organizationId, array $approvalIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $approvalIds))));
        if ($ids === []) {
            return [];
        }

        /** @var array<int, string> */
        return ApprovalRequest::query()
            ->where('organization_id', $organizationId)
            ->whereIn('id', $ids)
            ->pluck('status', 'id')
            ->map(fn (mixed $status): string => (string) $status)
            ->all();
    }

    public function exists(int $organizationId, int $approvalId): bool
    {
        return ApprovalRequest::query()
            ->where('organization_id', $organizationId)
            ->whereKey($approvalId)
            ->exists();
    }
}
