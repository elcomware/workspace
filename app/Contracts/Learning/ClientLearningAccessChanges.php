<?php

namespace App\Contracts\Learning;

use App\Models\Membership;
use App\Models\Organization;

interface ClientLearningAccessChanges
{
    public function changeForClient(Organization $organization, Membership $actor, int $clientId, int $grantId, string $decision, string $expectedState, int $expectedRevision, string $reason): void;
}
