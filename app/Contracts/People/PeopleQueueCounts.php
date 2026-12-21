<?php

namespace App\Contracts\People;

use App\Contracts\Workspace\Tally;

/**
 * Open queues of the people desk.
 */
final readonly class PeopleQueueCounts
{
    public function __construct(
        /** Applications still being assessed, of all applications. */
        public Tally $applicationsInReview = new Tally,
        /** Onboarding plans with unfinished tasks, of all plans. */
        public Tally $activeOnboarding = new Tally,
        /** Leave requests awaiting approval, of all requests. */
        public Tally $leaveRequests = new Tally,
    ) {}
}
