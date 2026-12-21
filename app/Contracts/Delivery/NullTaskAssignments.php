<?php

namespace App\Contracts\Delivery;

final class NullTaskAssignments implements TaskAssignments
{
    public function assign(int $organizationId, int $taskId, int $memberId): bool
    {
        return false;
    }
}
