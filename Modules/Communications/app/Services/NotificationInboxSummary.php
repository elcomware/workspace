<?php

namespace Modules\Communications\Services;

use App\Contracts\Communications\InboxSummary;
use Illuminate\Support\Facades\DB;
use Modules\Communications\Models\ConversationMessage;

/**
 * Inbox badge: unread messages from contacts in the shared inbox of an
 * organisation the user belongs to.
 */
final class NotificationInboxSummary implements InboxSummary
{
    public function unreadCount(int $userId, int $organizationId): int
    {
        $member = DB::table('memberships')
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->exists();

        if (! $member) {
            return 0;
        }

        return ConversationMessage::query()
            ->where('organization_id', $organizationId)
            ->where('direction', 'client')
            ->whereNull('read_at')
            ->count();
    }
}
