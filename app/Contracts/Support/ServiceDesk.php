<?php

namespace App\Contracts\Support;

use App\Contracts\Workspace\PrioritySource;
use App\Contracts\Workspace\Tally;
use Illuminate\Container\Attributes\Bind;

/**
 * Client support requests. `openRequests()` counts unresolved tickets of all
 * tickets. As a priority source it lists unresolved tickets to members
 * holding `support.manage` (urgent while still untouched).
 * Implemented by the Support module.
 */
#[Bind(NullServiceDesk::class)]
interface ServiceDesk extends PrioritySource
{
    public function openRequests(int $organizationId): Tally;

    public function unread(int $organizationId, int $memberId): int;
}
