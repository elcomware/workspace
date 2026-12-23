<?php

namespace Modules\Delivery\Services\PersonalWork;

use App\Contracts\Delivery\PersonalCalendarOccurrence;
use Illuminate\Support\Facades\DB;

final class LockedPersonalCalendarOccurrence implements PersonalCalendarOccurrence
{
    public function lockEligibleVersion(int $organization, int $owner, int $occurrence): ?int
    {
        $row = DB::table('personal_todo_occurrences')->where([
            'organization_id' => $organization,
            'owner_membership_id' => $owner,
            'id' => $occurrence,
        ])->whereIn('status', ['todo', 'in_progress', 'done'])->lockForUpdate()->first(['version']);

        return $row === null ? null : (int) $row->version;
    }
}
