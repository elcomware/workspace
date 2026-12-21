<?php

namespace App\Contracts\Delivery;

/**
 * One project as other modules may see it.
 */
final readonly class ProjectSummary
{
    public function __construct(
        public int $id,
        public string $name,
        public string $code,
        /** Client account the project is delivered for. */
        public int $accountId,
        public string $client,
        /** Delivery status: planning, active, on_hold, closed… */
        public string $status,
        /** Planned end date (Y-m-d), when set. */
        public ?string $due,
        public int $tasksTotal = 0,
        public int $tasksDone = 0,
    ) {}
}
