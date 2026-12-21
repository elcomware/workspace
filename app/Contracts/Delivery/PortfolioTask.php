<?php

namespace App\Contracts\Delivery;

/**
 * A task on a project board.
 */
final readonly class PortfolioTask
{
    /**
     * @param  'Backlog'|'To do'|'In progress'|'Review'|'Done'  $status  Normalised from the board column (Done when completed).
     * @param  'Low'|'Medium'|'High'  $priority
     * @param  string|null  $due  Y-m-d.
     */
    public function __construct(
        public int $id,
        public int $projectId,
        public int $laneId,
        public string $title,
        public string $description,
        public string $status,
        public string $priority,
        public int $points,
        public ?string $starts,
        public ?string $due,
        public ?int $assigneeMemberId,
        public ?string $assigneeName,
        public ?string $sprint,
        public bool $done,
    ) {}
}
