<?php

namespace App\Contracts\Delivery;

interface PersonalCalendarOccurrence
{
    /** Call from a transaction after locking the membership. Return the eligible row's version and hold its lock through commit. */
    public function lockEligibleVersion(int $organization, int $owner, int $occurrence): ?int;

    /** @return array{version:int,day:string,start:?string,end:?string}|null */
    public function lockEligibleTiming(int $organization, int $owner, int $occurrence): ?array;
}
