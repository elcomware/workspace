<?php

namespace App\Contracts\Access;

use App\Contracts\Workspace\PriorityContext;
use App\Contracts\Workspace\Tally;

final class NullPendingApprovals implements PendingApprovals
{
    public function awaiting(int $organizationId, ?int $memberId): Tally
    {
        return new Tally;
    }

    public function priorities(PriorityContext $context): array
    {
        return [];
    }
}
