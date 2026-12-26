<?php

namespace App\Contracts\Communications;

use App\Models\Membership;

final class NullInboxSummary implements InboxSummary
{
    public function unreadCount(Membership $member, array $permissions): int
    {
        return 0;
    }
}
