<?php

namespace Modules\Access\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Modules\Access\Models\AuditEvent;

/**
 * An allowlisted view of recorded evidence, not compliance or current coverage.
 * Do not load the audit payload, approval descriptions, reasons or member names.
 *
 * @phpstan-type Evidence array{state: 'recorded'|'missing'|'unavailable', event: 'closed'|'reopened'|'reviewed'|'approved'|null, occurredAt: string|null}
 */
final class ControlsEvidence
{
    /** @return array{period: Evidence, jurisdiction: Evidence, approval: Evidence} */
    public function forOrganization(int $organizationId, bool $financeAvailable, bool $jurisdictionAvailable): array
    {
        $period = null;
        if ($financeAvailable) {
            $closed = $this->event($organizationId, 'finance.period.closed', 'fiscal_period')->first(['id', 'occurred_at']);
            $reopened = $this->event($organizationId, 'finance.period.reopened', 'fiscal_period')->first(['id', 'occurred_at']);
            $period = match (true) {
                $closed === null => $reopened,
                $reopened === null => $closed,
                $closed->occurred_at->gt($reopened->occurred_at) => $closed,
                $closed->occurred_at->eq($reopened->occurred_at) && $closed->id > $reopened->id => $closed,
                default => $reopened,
            };
        }

        $review = $jurisdictionAvailable
            ? $this->event($organizationId, 'jurisdiction_review.recorded', 'jurisdiction_review')->whereNotNull('audit_events.actor_id')->first(['occurred_at'])
            : null;

        $approval = $this->event($organizationId, 'approval.step_decided', 'approval_step')
            ->join('approval_steps as step', function (JoinClause $join): void {
                $join->on('step.id', '=', 'audit_events.record_id')
                    ->on('step.organization_id', '=', 'audit_events.organization_id');
            })
            ->join('approval_requests as request', function (JoinClause $join): void {
                $join->on('request.id', '=', 'step.request_id')
                    ->on('request.organization_id', '=', 'step.organization_id');
            })
            ->where('step.decision', 'approved')
            ->whereNotNull('step.decided_at')
            ->whereColumn('audit_events.occurred_at', '>=', 'step.decided_at')
            ->whereColumn('audit_events.actor_id', 'step.approver_id')
            ->whereColumn('request.requested_by', '!=', 'step.approver_id')
            ->first(['audit_events.occurred_at']);

        return [
            'period' => $this->evidence($financeAvailable, $period, isset($closed) && $period === $closed ? 'closed' : 'reopened'),
            'jurisdiction' => $this->evidence($jurisdictionAvailable, $review, 'reviewed'),
            'approval' => $this->evidence(true, $approval, 'approved'),
        ];
    }

    /** @return Builder<AuditEvent> */
    private function event(int $organizationId, string $action, string $entity): Builder
    {
        return AuditEvent::query()
            ->where('audit_events.organization_id', $organizationId)
            ->where('audit_events.action', $action)
            ->where('audit_events.entity', $entity)
            ->whereNotNull('audit_events.record_id')
            ->orderByDesc('audit_events.occurred_at')
            ->orderByDesc('audit_events.id');
    }

    /**
     * @param  'closed'|'reopened'|'reviewed'|'approved'  $event
     * @return Evidence
     */
    private function evidence(bool $available, ?AuditEvent $audit, string $event): array
    {
        return [
            'state' => ! $available ? 'unavailable' : ($audit ? 'recorded' : 'missing'),
            'event' => $audit ? $event : null,
            'occurredAt' => $audit?->occurred_at->toIso8601String(),
        ];
    }
}
