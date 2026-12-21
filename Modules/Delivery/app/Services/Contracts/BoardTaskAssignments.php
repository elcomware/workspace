<?php

namespace Modules\Delivery\Services\Contracts;

use App\Contracts\Delivery\TaskAssignments;
use App\Models\Membership;
use Modules\Delivery\Models\Task;

final class BoardTaskAssignments implements TaskAssignments
{
    public function assign(int $organizationId, int $taskId, int $memberId): bool
    {
        if (! Membership::query()->where('organization_id', $organizationId)->whereKey($memberId)->exists()) {
            return false;
        }

        return Task::query()
            ->where('organization_id', $organizationId)
            ->whereKey($taskId)
            ->update(['assignee_id' => $memberId]) === 1;
    }
}
