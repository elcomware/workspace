<?php

namespace App\Contracts\Communications;

use App\Models\Membership;
use Illuminate\Container\Attributes\Bind;

/**
 * Inbox counts for the workspace header and navigation badge.
 * Implemented by the Communications module.
 */
#[Bind(NullInboxSummary::class)]
interface InboxSummary
{
    /** @param list<string> $permissions Current server-resolved global permission snapshot. */
    public function unreadCount(Membership $member, array $permissions): int;
}
