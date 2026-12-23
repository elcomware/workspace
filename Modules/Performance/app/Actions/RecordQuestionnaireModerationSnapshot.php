<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Modules\Performance\Models\QuestionnaireModerationSnapshot;
use Modules\Performance\Models\QuestionnaireScoringPolicy;
use Modules\Performance\Models\ReviewCycle;
use Modules\Performance\Models\ReviewTemplateVersion;
use Modules\Performance\Services\WeightedReviewScoring;
use Modules\Performance\Support\ReviewQuestionnaireAnswers;
use Modules\Performance\Support\ReviewTemplateAuthorizer;

/** Internal draft only; no consumer may treat a moderation snapshot as a released result. */
final class RecordQuestionnaireModerationSnapshot
{
    public function __construct(
        private readonly ReviewTemplateAuthorizer $authorizer,
        private readonly ReviewQuestionnaireAnswers $validator,
        private readonly WeightedReviewScoring $scorer,
        private readonly AuditTrail $audit,
    ) {}

    /**
     * @param  array<string,int>  $submissionIds  Evidence IDs the manager explicitly reviewed, keyed by role.
     * @param  array<string,array<string,string>>  $rubrics  Exact human-selected keys by role/question.
     */
    public function handle(Organization $org, Membership $actor, int $targetId, int $policyId, ?int $previousId, array $submissionIds, array $rubrics, string $reason): QuestionnaireModerationSnapshot
    {
        $this->authorizer->manager($org, $actor);
        if (! mb_check_encoding($reason, 'UTF-8') || str_contains($reason, chr(0))) {
            $this->invalid('Enter a reason of up to 500 characters.');
        }
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            $this->invalid('Enter a reason of up to 500 characters.');
        }

        return DB::transaction(function () use ($org, $actor, $targetId, $policyId, $previousId, $submissionIds, $rubrics, $reason): QuestionnaireModerationSnapshot {
            Membership::query()->where('organization_id', $org->id)->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $targets = DB::table('review_questionnaire_targets')->where('organization_id', $org->id)->where('id', $targetId);
            $cycleId = (clone $targets)->value('cycle_id');
            abort_if($cycleId === null, 404);
            $cycle = ReviewCycle::query()->where('organization_id', $org->id)->where('workflow', 'questionnaire')->whereKey((int) $cycleId)->lockForUpdate()->firstOrFail();
            $target = $targets->where('cycle_id', $cycle->id)->lockForUpdate()->firstOrFail();
            $this->authorizer->manager($org, $actor);

            $versionId = DB::table('review_questionnaire_launches')->where('organization_id', $org->id)
                ->where('cycle_id', $cycle->id)->where('id', $target->launch_id)->value('template_version_id');
            abort_if($versionId === null, 404);
            $version = ReviewTemplateVersion::query()->where('organization_id', $org->id)->whereKey((int) $versionId)->firstOrFail();
            $policyScope = QuestionnaireScoringPolicy::query()->where('organization_id', $org->id)->where('cycle_id', $cycle->id)->where('template_version_id', $version->id);
            $policy = (clone $policyScope)->whereKey($policyId)->firstOrFail();
            $latest = QuestionnaireModerationSnapshot::query()->where('organization_id', $org->id)->where('target_id', $targetId)->orderByDesc('version')->first();
            if (($latest->id ?? null) !== $previousId) {
                $this->invalid('The moderation changed. Refresh before saving.');
            }
            // Anchor the first moderation to the current policy. A correction
            // uses the original policy; later configuration never regrades it.
            $expectedPolicy = $latest->policy_id ?? (clone $policyScope)->orderByDesc('version')->value('id');
            if ((int) $expectedPolicy !== $policyId) {
                $this->invalid('Choose the scoring policy pinned to this moderation.');
            }

            $roles = array_column($version->definition['reviewers'], null, 'role');
            $seats = DB::table('review_questionnaire_assignments')->where('organization_id', $org->id)->where('target_id', $targetId)->orderBy('id')->lockForUpdate()->get()->keyBy('role');
            if (count($roles) !== $seats->count() || count($roles) !== count($submissionIds) || array_diff_key($roles, $submissionIds) !== []) {
                $this->invalid('Confirm every submitted review before moderating.');
            }
            $seatIds = $seats->pluck('id')->all();
            $submissions = DB::table('review_questionnaire_submissions')->where('organization_id', $org->id)
                ->whereIn('assignment_id', $seatIds)->get()->keyBy('assignment_id');
            $events = DB::table('review_questionnaire_reassignments')->where('organization_id', $org->id)
                ->whereIn('assignment_id', $seatIds)->selectRaw('assignment_id, max(id) as latest_id')->groupBy('assignment_id')->pluck('latest_id', 'assignment_id');
            $answers = [];
            $pinned = [];
            foreach ($roles as $role => $rule) {
                $seat = $seats->get($role);
                $submission = $seat !== null ? $submissions->get($seat->id) : null;
                if ($seat === null || $submission === null || (int) $submission->id !== $submissionIds[$role]
                    || (int) $submission->submitted_by !== (int) $seat->reviewer_membership_id
                    || ! BigDecimal::of((string) $seat->performance_weight)->isEqualTo($rule['performance'])
                    || ! BigDecimal::of((string) $seat->development_weight)->isEqualTo($rule['development'])) {
                    $this->invalid('Confirm every submitted review before moderating.');
                }
                $answers[$role] = $this->validator->validate($version->definition, json_decode((string) $submission->answers, true, 512, JSON_THROW_ON_ERROR));
                $pinned[$role] = [
                    'assignment' => (int) $seat->id, 'submission' => (int) $submission->id,
                    'reviewer_employee' => (int) $seat->reviewer_employee_id, 'reviewer_membership' => (int) $seat->reviewer_membership_id,
                    'reassignment' => $events->has($seat->id) ? (int) $events->get($seat->id) : null,
                    'digest' => hash('sha256', json_encode($answers[$role], JSON_THROW_ON_ERROR)),
                ];
            }
            $evidenceHash = hash('sha256', json_encode($pinned, JSON_THROW_ON_ERROR));
            if ($latest !== null && ! hash_equals((string) ($latest->evidence['digest'] ?? ''), $evidenceHash)) {
                $this->invalid('The review evidence changed. Refresh before moderating.');
            }

            try {
                $result = $this->scorer->calculateExact($version->definition, $answers, $rubrics);
            } catch (InvalidArgumentException) {
                $this->invalid('Choose published rubric levels for the reviewed answers.');
            }
            $assessed = false;
            foreach ($result['axes'] as $axis) {
                if ($axis['state'] !== 'not_scored') {
                    $assessed = true;
                    if ($axis['state'] !== 'scored') {
                        $this->invalid('Complete the scored evidence and rubric choices before moderating.');
                    }
                }
            }
            if (! $assessed || ! $result['evidenceComplete']) {
                $this->invalid('Complete the scored evidence and rubric choices before moderating.');
            }
            $grade = null;
            $exactPerformance = $result['exactAxes']['performance'] ?? null;
            if ($exactPerformance !== null) {
                $score = BigRational::of($exactPerformance);
                foreach ($policy->definition['gradeBands'] as $band) {
                    if ($score->isGreaterThanOrEqualTo($band['minimum'])) {
                        $grade = $band['key'];
                    }
                }
            }

            $manager = $this->authorizer->manager($org, $actor);
            $snapshot = QuestionnaireModerationSnapshot::query()->create([
                'organization_id' => $org->id, 'cycle_id' => $cycle->id, 'target_id' => $targetId, 'launch_id' => (int) $target->launch_id, 'template_version_id' => $version->id,
                'policy_id' => $policyId, 'predecessor_id' => $previousId, 'moderated_by' => $manager->id, 'version' => ($latest->version ?? 0) + 1,
                'evidence' => ['digest' => $evidenceHash, 'seats' => $pinned],
                'scoring' => ['method' => 'questionnaire-v1', 'grade' => $grade, 'rubrics' => $rubrics, 'result' => $result],
                'reason' => $reason, 'moderated_at' => now(),
            ]);
            $this->audit->record($org, $manager, 'performance.questionnaire.moderation_recorded', 'questionnaire_moderation_snapshot', $snapshot->id, [
                'cycle_id' => $cycle->id, 'target_id' => $targetId, 'policy_id' => $policyId, 'predecessor_id' => $previousId,
            ]);

            return $snapshot;
        }, 3);
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['moderation' => __($message)]);
    }
}
