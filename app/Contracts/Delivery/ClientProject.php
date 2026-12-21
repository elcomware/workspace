<?php

namespace App\Contracts\Delivery;

/**
 * A project as its client sees it, and as support and the portal refer to it.
 */
final readonly class ClientProject
{
    /**
     * @param  'Discover'|'Develop'|'Deploy'|'Complete'|string  $stage
     */
    public function __construct(
        public int $id,
        public string $code,
        public string $name,
        public int $accountId,
        /** Client account name. */
        public string $client,
        public ?int $ownerMemberId,
        public string $ownerName,
        /** Agreed delivery date (Y-m-d), when set. */
        public ?string $due,
        public string $stage,
        /** True when the team has opened client review for the project. */
        public bool $clientAccess,
        public int $tasksTotal = 0,
        public int $tasksDone = 0,
    ) {}
}
