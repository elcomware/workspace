<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\People\ReviewStaffDirectory;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\ReviewCycle;
use Modules\Performance\Support\QuestionnaireReviewerAccess;
use Modules\Performance\Support\ReviewTemplateAuthorizer;

/** Append history before replacing the live seat. The stable seat ID keeps its answer FK. */
final class ReassignQuestionnaireReviewer
{
    public function __construct(private readonly ReviewTemplateAuthorizer $authorizer, private readonly ReviewStaffDirectory $staff, private readonly QuestionnaireReviewerAccess $reviewers, private readonly AuditTrail $audit, private readonly AccessControl $access) {}

    public function handle(Organization $org, Membership $actor, int $assignment, int $version, int $previousEvent, int $replacementEmployee, string $reason): int
    {
        $this->authorizer->manager($org, $actor);
        $reason = trim($reason);
        if ($assignment < 1 || $version < 1 || $replacementEmployee < 1 || $previousEvent < 0 || $reason === '' || mb_strlen($reason) > 500) {
            $this->invalid('Choose an eligible replacement and enter a reason.');
        }

        return DB::transaction(function () use ($org, $actor, $assignment, $version, $previousEvent, $replacementEmployee, $reason): int {
            Membership::query()->where('organization_id', $org->id)->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $target = DB::table('review_questionnaire_assignments as a')
                ->join('review_questionnaire_targets as t', fn ($j) => $j->on('t.organization_id', 'a.organization_id')->on('t.id', 'a.target_id'))
                ->join('review_questionnaire_launches as l', fn ($j) => $j->on('l.organization_id', 't.organization_id')->on('l.id', 't.launch_id')->on('l.cycle_id', 't.cycle_id'))
                ->join('review_roster_proposals as r', fn ($j) => $j->on('r.organization_id', 'l.organization_id')->on('r.id', 'l.roster_id'))
                ->where('a.organization_id', $org->id)->where('a.id', $assignment)
                ->first(['t.cycle_id', 't.subject_kind', 't.employee_id', 't.team_id', 't.unit_id', 'l.template_version_id', 'r.include_descendants']);
            abort_if($target === null, 404);
            $cycle = ReviewCycle::query()->where('organization_id', $org->id)->whereKey((int) $target->cycle_id)->lockForUpdate()->firstOrFail();
            $this->authorizer->manager($org, $actor);
            $seat = DB::table('review_questionnaire_assignments')->where('organization_id', $org->id)->where('id', $assignment)->lockForUpdate()->first();
            abort_if($seat === null, 404);
            $today = now()->toDateString();
            $latest = (int) DB::table('review_questionnaire_reassignments')->where('organization_id', $org->id)->where('assignment_id', $assignment)->max('id');
            if ((int) $target->template_version_id !== $version || $latest !== $previousEvent
                || $cycle->workflow !== 'questionnaire' || $cycle->status !== 'open' || $today < $cycle->starts->toDateString() || $today > $cycle->ends->toDateString()
                || DB::table('review_questionnaire_submissions')->where('organization_id', $org->id)->where('assignment_id', $assignment)->exists()) {
                $this->invalid('Refresh the assignment and choose an open, unsubmitted review.');
            }
            if ($seat->role === 'self' && $target->subject_kind === 'employee') {
                $this->invalid('An individual self review cannot be reassigned.');
            }
            $scope = $this->reviewers->scope($org, $today);
            $candidate = null;
            $subjectMembership = null;
            foreach ($this->staff->onDate($org->id, $today) as $person) {
                if ($person->employeeId === $replacementEmployee) {
                    $candidate = $person;
                }
                if ($target->employee_id !== null && $person->employeeId === (int) $target->employee_id) {
                    $subjectMembership = $person->membershipId;
                }
            }
            $target->role = $seat->role;
            if ($candidate === null || $candidate->membershipId === null || ! in_array($candidate->membershipId, $scope->activeMembershipIds, true)
                || $candidate->membershipId === (int) $seat->reviewer_membership_id || $candidate->employeeId === (int) $target->employee_id
                || $candidate->membershipId === $subjectMembership || ! $this->reviewers->canRepresent($actorForSeat = $this->member($org, $candidate->membershipId), $candidate, $target, $scope)
                || DB::table('review_questionnaire_assignments')->where('organization_id', $org->id)->where('target_id', (int) $seat->target_id)->where('reviewer_membership_id', $candidate->membershipId)->exists()) {
                $this->invalid('Choose an eligible replacement and enter a reason.');
            }

            $manager = $this->authorizer->manager($org, $actor);
            $freshAccount = $this->access->activeMembership($actorForSeat->user()->firstOrFail(), $org);
            if ($freshAccount === null || $freshAccount->id !== $actorForSeat->id) {
                $this->invalid('Choose an eligible replacement and enter a reason.');
            }
            $changedAt = now();
            $id = (int) DB::table('review_questionnaire_reassignments')->insertGetId([
                'organization_id' => $org->id, 'assignment_id' => $assignment, 'template_version_id' => $version, 'role' => $seat->role,
                'from_employee_id' => (int) $seat->reviewer_employee_id, 'from_membership_id' => (int) $seat->reviewer_membership_id, 'from_assigned_at' => $seat->assigned_at,
                'to_employee_id' => $replacementEmployee, 'to_membership_id' => $actorForSeat->id, 'changed_by' => $manager->id, 'changed_at' => $changedAt,
                'reason' => $reason, 'performance_weight' => $seat->performance_weight, 'development_weight' => $seat->development_weight,
            ]);
            DB::table('review_questionnaire_assignments')->where('organization_id', $org->id)->where('id', $assignment)
                ->update(['reviewer_employee_id' => $replacementEmployee, 'reviewer_membership_id' => $actorForSeat->id, 'assigned_at' => $changedAt]);
            $this->audit->record($org, $manager, 'performance.questionnaire.reassigned', 'review_questionnaire_assignment', $assignment,
                ['event_id' => $id, 'template_version_id' => $version, 'from_membership_id' => (int) $seat->reviewer_membership_id, 'to_membership_id' => $actorForSeat->id]);

            return $id;
        }, 3);
    }

    private function member(Organization $org, int $id): Membership
    {
        return Membership::query()->where('organization_id', $org->id)->whereKey($id)->firstOrFail();
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['assignment' => __($message)]);
    }
}
