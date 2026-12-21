<?php

namespace App\Contracts\Support;

use App\Contracts\Workspace\PriorityContext;
use App\Contracts\Workspace\Tally;

final class NullServiceDesk implements ServiceDesk
{
    public function openRequests(int $organizationId): Tally
    {
        return new Tally;
    }

    public function priorities(PriorityContext $context): array
    {
        return [];
    }

    public function unread(int $organizationId, int $memberId): int
    {
        return 0;
    }
}
