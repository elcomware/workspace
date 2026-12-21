<?php

namespace App\Contracts\Delivery;

use Illuminate\Container\Attributes\Bind;

/**
 * Reassigns delivery tasks from outside the board (the team desk).
 * Implemented by the Delivery module.
 */
#[Bind(NullTaskAssignments::class)]
interface TaskAssignments
{
    /**
     * Gives the task to another member of the same organisation.
     * Returns false when the task or the member is not in that organisation.
     */
    public function assign(int $organizationId, int $taskId, int $memberId): bool;
}
