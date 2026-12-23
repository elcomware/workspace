<?php

namespace Modules\Delivery\Services\PersonalWork;

use App\Contracts\Delivery\PersonalCalendarOccurrence;
use Illuminate\Support\Facades\DB;

final class LockedPersonalCalendarOccurrence implements PersonalCalendarOccurrence
{
    public function lockEligibleVersion(int $organization, int $owner, int $occurrence): ?int
    {
        return $this->lockEligibleTiming($organization, $owner, $occurrence)['version'] ?? null;
    }

    public function lockEligibleTiming(int $organization, int $owner, int $occurrence): ?array
    {
        $row = DB::table('personal_todo_occurrences')->where([
            'organization_id' => $organization,
            'owner_membership_id' => $owner,
            'id' => $occurrence,
        ])->whereIn('status', ['todo', 'in_progress', 'done'])->lockForUpdate()->first(['version', 'due_on', 'start_at', 'end_at']);

        return $row === null ? null : [
            'version' => (int) $row->version,
            'day' => (string) $row->due_on,
            'start' => $row->start_at === null ? null : (string) $row->start_at,
            'end' => $row->end_at === null ? null : (string) $row->end_at,
        ];
    }

    public function eligibleVersions(int $organization, int $owner, array $occurrences): array
    {
        return DB::table('personal_todo_occurrences')->where(['organization_id' => $organization, 'owner_membership_id' => $owner])
            ->whereIntegerInRaw('id', array_slice($occurrences, 0, 25))->whereIn('status', ['todo', 'in_progress', 'done'])
            ->pluck('version', 'id')->mapWithKeys(static fn ($version, $id): array => [(int) $id => (int) $version])->all();
    }
}
