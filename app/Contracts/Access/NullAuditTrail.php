<?php

namespace App\Contracts\Access;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\Log;

/** Without the Access module there is no audit store: write to the log instead. */
final class NullAuditTrail implements AuditTrail
{
    public function record(
        Organization $organization,
        ?Membership $actor,
        string $action,
        string $entity,
        ?int $recordId = null,
        ?array $changes = null,
    ): void {
        Log::info('audit', [
            'organization_id' => $organization->id,
            'actor_id' => $actor?->id,
            'action' => $action,
            'entity' => $entity,
            'record_id' => $recordId,
            'changes' => $changes,
        ]);
    }
}
