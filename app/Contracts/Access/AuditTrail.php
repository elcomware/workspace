<?php

namespace App\Contracts\Access;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Container\Attributes\Bind;

/**
 * The organisation's append-only audit log. Every module records its writes
 * here ("opportunity.stage_changed", "payslip.issued", …).
 * Implemented by the Access module.
 */
#[Bind(NullAuditTrail::class)]
interface AuditTrail
{
    /**
     * @param  string  $action  dotted verb, e.g. "project.created"
     * @param  string  $entity  record type, e.g. "project"
     * @param  array<string, mixed>|null  $changes
     */
    public function record(
        Organization $organization,
        ?Membership $actor,
        string $action,
        string $entity,
        ?int $recordId = null,
        ?array $changes = null,
    ): void;
}
