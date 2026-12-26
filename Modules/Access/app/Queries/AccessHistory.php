<?php

namespace Modules\Access\Queries;

use App\Contracts\Access\ClientSecurityHistory;
use App\Models\Organization;
use Modules\Access\Models\AuditEvent;

/** A narrow, read-only projection; never return arbitrary audit metadata. */
final class AccessHistory implements ClientSecurityHistory
{
    /** @return array<string,mixed> */
    public function clientSecurity(Organization $organization, int $userId, int $page): array
    {
        return $this->read($organization, 'client_account', $userId, $page);
    }

    /** @return array<string,mixed> */
    public function read(Organization $organization, string $entity, int $record, int $page): array
    {
        $actions = match ($entity) {
            'role' => ['role.created', 'role.permissions_synced', 'role.canonical_permissions_updated'],
            'role_assignment' => ['role.assigned', 'role.revoked'],
            'membership' => ['member.status_updated', 'member.password_reset_requested', 'member.password_reset_sent'],
            'client_account' => ['client.password_reset_requested', 'client.password_reset_sent'],
            default => throw new \InvalidArgumentException('Unsupported access history.'),
        };
        $events = AuditEvent::query()->where('audit_events.organization_id', $organization->id)
            ->where('entity', $entity)->where('record_id', $record)->whereIn('action', $actions)
            ->leftJoin('memberships as actor', fn ($join) => $join->on('actor.organization_id', 'audit_events.organization_id')->on('actor.id', 'audit_events.actor_id'))
            ->leftJoin('users as actor_user', 'actor_user.id', '=', 'actor.user_id')
            ->orderByDesc('occurred_at')->orderByDesc('audit_events.id')
            ->simplePaginate(20, ['audit_events.id', 'action', 'occurred_at', 'changes', 'actor_user.name as actor_name'], 'page', $page);

        return [
            'events' => $events->getCollection()->map(static function (AuditEvent $event): array {
                $changes = $event->changes ?? [];
                $reason = in_array($event->action, ['role.canonical_permissions_updated', 'member.status_updated', 'member.password_reset_requested', 'client.password_reset_requested'], true) && is_string($changes['reason'] ?? null) ? $changes['reason'] : null;

                return [
                    'id' => $event->id, 'action' => $event->action,
                    'actor' => $event->getAttribute('actor_name'), 'occurredAt' => $event->occurred_at->toIso8601String(),
                    'reason' => $reason,
                    'fromStatus' => $event->action === 'member.status_updated' && in_array($changes['from'] ?? null, ['active', 'suspended', 'invited'], true) ? $changes['from'] : null,
                    'toStatus' => $event->action === 'member.status_updated' && in_array($changes['to'] ?? null, ['active', 'suspended', 'invited'], true) ? $changes['to'] : null,
                    'addedCount' => is_array($changes['added'] ?? null) ? count($changes['added']) : null,
                    'removedCount' => is_array($changes['removed'] ?? null) ? count($changes['removed']) : null,
                ];
            })->all(),
            'page' => $events->currentPage(), 'hasMore' => $events->hasMorePages(),
        ];
    }
}
