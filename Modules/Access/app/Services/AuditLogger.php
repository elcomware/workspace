<?php

namespace Modules\Access\Services;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Str;
use Modules\Access\Models\AuditEvent;

final class AuditLogger implements AuditTrail
{
    /**
     * @param  array<string, mixed>|null  $changes
     */
    public function record(
        Organization $organization,
        ?Membership $actor,
        string $action,
        string $entity,
        ?int $recordId = null,
        ?array $changes = null,
    ): void {
        AuditEvent::create([
            'organization_id' => $organization->id,
            'actor_id' => $actor?->id,
            'action' => $action,
            'entity' => $entity,
            'record_id' => $recordId,
            'request_id' => (string) Str::uuid(),
            'occurred_at' => now(),
            'changes' => $changes,
        ]);
    }
}
