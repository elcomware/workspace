<?php

namespace App\Contracts\Communications;

final class NullInboxSummary implements InboxSummary
{
    public function unreadCount(int $userId, int $organizationId): int
    {
        return 0;
    }
}
