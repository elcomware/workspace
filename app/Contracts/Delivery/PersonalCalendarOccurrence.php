<?php

namespace App\Contracts\Delivery;

interface PersonalCalendarOccurrence
{
    /** Call from a transaction after locking the membership. Return the eligible row's version and hold its lock through commit. */
    public function lockEligibleVersion(int $organization, int $owner, int $occurrence): ?int;

    /** @return array{version:int,day:string,start:?string,end:?string}|null */
    public function lockEligibleTiming(int $organization, int $owner, int $occurrence): ?array;

    /**
     * Only eligible current owned rows, never title, timing, notes or foreign IDs.
     *
     * @param  list<int>  $occurrences
     * @return array<int,int>
     */
    public function eligibleVersions(int $organization, int $owner, array $occurrences): array;
}
