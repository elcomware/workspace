<?php

namespace App\Contracts\People;

use App\Contracts\Workspace\PrioritySource;
use Illuminate\Container\Attributes\Bind;

/**
 * Read model of the people desk (hiring, onboarding, leave) for dashboards
 * and reports. As a priority source it lists unfinished onboarding tasks the
 * member owns or coordinates.
 * Implemented by the People module.
 */
#[Bind(NullPeopleQueues::class)]
interface PeopleQueues extends PrioritySource
{
    public function queues(int $organizationId): PeopleQueueCounts;
}
