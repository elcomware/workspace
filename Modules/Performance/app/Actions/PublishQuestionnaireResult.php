<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\QuestionnaireModerationSnapshot;
use Modules\Performance\Models\QuestionnaireResultPublication;
use Modules\Performance\Models\QuestionnaireScoringPolicy;
use Modules\Performance\Models\ReviewCycle;
use Modules\Performance\Support\QuestionnaireNineBox;
use Modules\Performance\Support\QuestionnairePublicationAudience;
use Modules\Performance\Support\ReviewTemplateAuthorizer;

final class PublishQuestionnaireResult
{
    public function __construct(
        private readonly ReviewTemplateAuthorizer $authorizer,
        private readonly QuestionnairePublicationAudience $audience,
        private readonly QuestionnaireNineBox $nineBox,
        private readonly AuditTrail $audit,
        private readonly AccessControl $permissionWitness,
    ) {}

    public function handle(Organization $org, Membership $actor, int $targetId, int $expectedModerationId, ?int $expectedPublicationId, bool $confirmed, string $reason): QuestionnaireResultPublication
    {
        $this->authorizer->manager($org, $actor);
        $reason = trim($reason);
        if (! $confirmed || ! mb_check_encoding($reason, 'UTF-8') || $reason === '' || mb_strlen($reason) > 500 || str_contains($reason, chr(0))) {
            $this->invalid('Confirm the reviewed result and enter a reason.');
        }

        return DB::transaction(function () use ($org, $actor, $targetId, $expectedModerationId, $expectedPublicationId, $reason): QuestionnaireResultPublication {
            $this->permissionWitness->lockGlobalPermission($org, $actor, 'performance.manage');
            $targetQuery = DB::table('review_questionnaire_targets')->where('organization_id', $org->id)->where('id', $targetId);
            $cycleId = (clone $targetQuery)->value('cycle_id');
            abort_if($cycleId === null, 404);
            $cycle = ReviewCycle::query()->where('organization_id', $org->id)->where('workflow', 'questionnaire')->whereKey((int) $cycleId)->lockForUpdate()->firstOrFail();
            $target = $targetQuery->where('cycle_id', $cycle->id)->lockForUpdate()->firstOrFail();
            $this->authorizer->manager($org, $actor);

            $moderated = QuestionnaireModerationSnapshot::query()->where('organization_id', $org->id)->where('target_id', $targetId)->where('cycle_id', $cycle->id)->orderByDesc('version')->first();
            $latest = QuestionnaireResultPublication::query()->where('organization_id', $org->id)->where('target_id', $targetId)->orderByDesc('version')->first();
            if (($latest->id ?? null) !== $expectedPublicationId || $moderated === null || $moderated->id !== $expectedModerationId) {
                $this->invalid('The reviewed result changed. Refresh before publishing.');
            }
            if ($latest !== null) {
                $previousModeration = QuestionnaireModerationSnapshot::query()->where('organization_id', $org->id)->where('target_id', $targetId)->whereKey($latest->moderation_snapshot_id)->firstOrFail();
                if ($moderated->version <= $previousModeration->version) {
                    $this->invalid('Save a new moderation correction before publishing again.');
                }
            }
            $score = $moderated->scoring['result'];
            $axes = [];
            foreach (['performance', 'development'] as $axis) {
                $value = $score['axes'][$axis] ?? null;
                if (($value['state'] ?? null) === 'scored' && is_string($value['score'] ?? null) && is_string($score['exactAxes'][$axis] ?? null)) {
                    $axes[$axis] = $value['score'];
                } elseif (($value['state'] ?? null) === 'not_scored') {
                    $axes[$axis] = null;
                } else {
                    $this->invalid('Only complete moderated results can be published.');
                }
            }
            if (($score['evidenceComplete'] ?? false) !== true || ($axes['performance'] === null && $axes['development'] === null)) {
                $this->invalid('Only complete moderated results can be published.');
            }
            $templateVersionId = (int) $moderated->getAttribute('template_version_id');
            $policy = QuestionnaireScoringPolicy::query()->where('organization_id', $org->id)->where('cycle_id', $cycle->id)
                ->where('template_version_id', $templateVersionId)->whereKey($moderated->policy_id)->firstOrFail();
            // Never substitute the latest policy or give a correction to a new audience.
            $lead = $latest === null ? $this->audience->lead($org, $target, now()->toDateString()) : $latest->audience_membership_id;
            $subject = $latest?->subject_membership_id;
            if ($latest === null && $target->subject_kind === 'employee') {
                $currentSubject = $this->audience->subject($org, $target, now()->toDateString());
                $selfEvidence = $moderated->evidence['seats']['self'] ?? null;
                $confirmedSelf = is_array($selfEvidence) && ($selfEvidence['reviewer_employee'] ?? null) === (int) $target->employee_id
                    && ($selfEvidence['reassignment'] ?? null) === null && is_int($selfEvidence['reviewer_membership'] ?? null) ? $selfEvidence['reviewer_membership'] : null;
                $launchSubject = $target->subject_membership_id_at_launch === null ? $confirmedSelf : (int) $target->subject_membership_id_at_launch;
                // Current mapping alone never establishes who the employee was at launch.
                if ($launchSubject !== null && $launchSubject === $currentSubject && ($selfEvidence === null || $confirmedSelf === $launchSubject)) {
                    $subject = $launchSubject;
                }
            }
            $projected = [
                'method' => 'questionnaire-publication-v1',
                'axes' => $axes,
                'grade' => $moderated->scoring['grade'] ?? null,
                'nineBox' => $this->nineBox->describe((string) $target->subject_kind, $score['exactAxes'], $policy->definition['axisThresholds']),
                'policyVersion' => $policy->version,
                'moderationVersion' => $moderated->version,
            ];

            $manager = $this->permissionWitness->lockGlobalPermission($org, $actor, 'performance.manage');
            $publication = QuestionnaireResultPublication::query()->create([
                'organization_id' => $org->id, 'target_id' => $targetId, 'moderation_snapshot_id' => $moderated->id,
                'predecessor_id' => $expectedPublicationId, 'published_by' => $manager->id, 'audience_membership_id' => $lead, 'subject_membership_id' => $subject,
                'version' => ($latest->version ?? 0) + 1, 'result' => $projected, 'reason' => $reason, 'published_at' => now(),
            ]);
            $this->audit->record($org, $manager, 'performance.questionnaire.result_published', 'questionnaire_result_publication', $publication->id, [
                'target_id' => $targetId, 'moderation_snapshot_id' => $moderated->id, 'policy_id' => $policy->id, 'predecessor_id' => $expectedPublicationId,
            ]);

            return $publication;
        }, 3);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['publication' => __($message)]);
    }
}
