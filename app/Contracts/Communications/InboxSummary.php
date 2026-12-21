<?php

namespace App\Contracts\Communications;

use Illuminate\Container\Attributes\Bind;

/**
 * Inbox counts for the workspace header and navigation badge.
 * Implemented by the Communications module.
 */
#[Bind(NullInboxSummary::class)]
interface InboxSummary
{
    public function unreadCount(int $userId, int $organizationId): int;
}
