<?php

namespace App\Contracts\Delivery;

/**
 * Health and delivery progress snapshot for a Delivery project linked to a
 * strategic initiative. Plain readonly values only.
 */
final readonly class InitiativeProjectHealth
{
    /**
     * @param  'on_track'|'at_risk'|'off_track'|'completed'  $health
     */
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public string $status,
        public string $health,
        public int $progressPercent,
        public ?string $starts,
        public ?string $ends,
        public int $tasksTotal,
        public int $tasksDone,
        public int $overdueTasks,
        public string $client,
    ) {}
}
