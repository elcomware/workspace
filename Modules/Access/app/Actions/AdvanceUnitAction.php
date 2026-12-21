<?php

namespace Modules\Access\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Unit;
use Modules\Access\Models\UnitAction;
use Modules\Access\Services\UnitDeskRules;

/**
 * Moves a unit action through review: submit (needs evidence), approve or
 * request changes (reviewer, needs a rationale), then mark complete.
 */
final class AdvanceUnitAction
{
    public function __construct(
        private readonly UnitDeskRules $rules,
        private readonly AuditTrail $audit,
    ) {}

    public function handle(Organization $organization, Membership $actor, UnitAction $action, string $status, string $note): UnitAction
    {
        if ($action->organization_id !== $organization->id) {
            abort(404);
        }
        $unit = Unit::query()->whereKey($action->unit_id)->firstOrFail();
        $note = trim($note);

        $allowed = match ($status) {
            'For review' => in_array($action->status, ['Planned', 'In progress', 'Changes needed'], true) && $this->rules->mayEdit($actor, $action, $unit),
            'Approved', 'Changes needed' => $action->status === 'For review' && $this->rules->mayReview($actor, $action),
            'Complete' => $action->status === 'Approved' && $this->rules->mayEdit($actor, $action, $unit),
            default => false,
        };
        if (! $allowed) {
            abort(403, 'You cannot move this action to '.$status.'.');
        }

        if ($status === 'For review' && trim((string) $action->evidence) === '') {
            throw ValidationException::withMessages(['evidence' => 'Add a record before submitting for review.']);
        }
        $review = in_array($status, ['Approved', 'Changes needed'], true);
        if ($review && $note === '') {
            throw ValidationException::withMessages(['note' => 'Give a decision rationale.']);
        }

        $trail = $action->trail;
        array_unshift($trail, ['at' => now()->toISOString(), 'by' => $actor->id, 'status' => $status, 'note' => $review ? $note : $action->note]);
        $action->fill([
            'status' => $status,
            'review_note' => $review ? $note : $action->review_note,
            'trail' => $trail,
        ])->save();

        $this->audit->record($organization, $actor, 'unit_action.status_changed', 'unit_action', $action->id, [
            'status' => $status,
        ]);

        return $action;
    }
}
