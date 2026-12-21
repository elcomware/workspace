<?php

namespace App\Contracts\People;

use App\Contracts\Workspace\PriorityContext;

final class NullPeopleQueues implements PeopleQueues
{
    public function queues(int $organizationId): PeopleQueueCounts
    {
        return new PeopleQueueCounts;
    }

    public function priorities(PriorityContext $context): array
    {
        return [];
    }
}
