<?php

namespace App\Contracts\Delivery;

/**
 * A board column of a project and the task status it stands for.
 */
final readonly class PortfolioLane
{
    /**
     * @param  'Backlog'|'To do'|'In progress'|'Review'|'Done'  $status
     */
    public function __construct(
        public int $id,
        public string $name,
        public string $status,
    ) {}
}
