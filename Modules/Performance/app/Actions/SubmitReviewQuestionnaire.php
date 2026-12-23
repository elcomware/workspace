<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\People\ReviewStaffDirectory;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\ReviewCycle;
use Modules\Performance\Models\ReviewTemplateVersion;
use Modules\Performance\Support\QuestionnaireReviewerAccess;
use Modules\Performance\Support\ReviewQuestionnaireAnswers;

/** Only the assigned, currently eligible reviewer can submit the frozen questionnaire. */
final class SubmitReviewQuestionnaire
{
    public function __construct(private readonly AccessControl $access, private readonly ReviewStaffDirectory $staff, private readonly ReviewQuestionnaireAnswers $validator, private readonly AuditTrail $audit, private readonly QuestionnaireReviewerAccess $reviewers) {}

    /** @param array<array-key,mixed> $answers */
    public function handle(Organization $org, Membership $actor, int $assignmentId, array $answers): int
    {
        $member = $this->current($org, $actor);

        return DB::transaction(function () use ($org, $actor, $member, $assignmentId, $answers): int {
            $candidate = DB::table('review_questionnaire_assignments as a')
                ->join('review_questionnaire_targets as t', fn ($j) => $j->on('t.organization_id', 'a.organization_id')->on('t.id', 'a.target_id'))
                ->where('a.organization_id', $org->id)->where('a.id', $assignmentId)->where('a.reviewer_membership_id', $member->id)
                ->first(['t.cycle_id']);
            abort_if($candidate === null, 404);
            $cycle = ReviewCycle::query()->where('organization_id', $org->id)->whereKey((int) $candidate->cycle_id)->lockForUpdate()->firstOrFail();
            $member = $this->current($org, $actor);
            $assignment = DB::table('review_questionnaire_assignments')->where('organization_id', $org->id)->where('id', $assignmentId)->where('reviewer_membership_id', $member->id)->lockForUpdate()->first();
            abort_if($assignment === null, 404);
            $today = now()->toDateString();
            $target = DB::table('review_questionnaire_targets as t')
                ->join('review_questionnaire_launches as l', fn ($j) => $j->on('t.organization_id', 'l.organization_id')->on('t.launch_id', 'l.id')->on('t.cycle_id', 'l.cycle_id'))
                ->join('review_roster_proposals as r', fn ($j) => $j->on('r.organization_id', 'l.organization_id')->on('r.id', 'l.roster_id'))
                ->where('t.organization_id', $org->id)->where('t.id', (int) $assignment->target_id)->where('t.cycle_id', $cycle->id)
                ->first(['l.template_version_id', 't.subject_kind', 't.team_id', 't.unit_id', 'r.include_descendants']);
            abort_if($target === null, 404);
            $target->role = $assignment->role;
            $this->eligible($org, $member, (int) $assignment->reviewer_employee_id, $today, $target);
            if ($cycle->workflow !== 'questionnaire' || $cycle->status !== 'open' || $today < $cycle->starts->toDateString() || $today > $cycle->ends->toDateString()) {
                $this->invalid('The review cycle is not open.');
            }
            $version = ReviewTemplateVersion::query()->where('organization_id', $org->id)->whereKey((int) $target->template_version_id)->firstOrFail();
            if (DB::table('review_questionnaire_submissions')->where('organization_id', $org->id)->where('assignment_id', $assignmentId)->exists()) {
                $this->invalid('This questionnaire has already been submitted.');
            }
            $checked = $this->validator->validate($version->definition, $answers);
            $member = $this->current($org, $actor);
            $this->eligible($org, $member, (int) $assignment->reviewer_employee_id, $today, $target);
            $id = (int) DB::table('review_questionnaire_submissions')->insertGetId(['organization_id' => $org->id, 'assignment_id' => $assignmentId, 'submitted_by' => $member->id, 'answers' => json_encode($checked, JSON_THROW_ON_ERROR), 'submitted_at' => now()]);
            $this->audit->record($org, $member, 'performance.questionnaire.submitted', 'review_questionnaire_submission', $id, ['assignment_id' => $assignmentId, 'template_version_id' => $version->id, 'answers' => count($checked)]);

            return $id;
        }, 3);
    }

    private function eligible(Organization $org, Membership $member, int $employeeId, string $today, \stdClass $target): void
    {
        foreach ($this->staff->onDate($org->id, $today) as $person) {
            if ($person->employeeId === $employeeId && $person->membershipId === $member->id) {
                if ($target->role === 'self' && in_array($target->subject_kind, ['team', 'unit'], true)
                    && ! $this->reviewers->canRepresent($member, $person, $target, $this->reviewers->scope($org, $today))) {
                    abort(404);
                }

                return;
            }
        }
        throw new AuthorizationException;
    }

    private function current(Organization $org, Membership $actor): Membership
    {
        $member = $this->access->activeMembership($actor->user()->firstOrFail(), $org);
        if ($member === null || $member->id !== $actor->id) {
            throw new AuthorizationException;
        }

        return $member;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['answers' => __($message)]);
    }
}
