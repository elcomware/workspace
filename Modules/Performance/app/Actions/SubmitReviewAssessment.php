<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\Appraisal;
use Modules\Performance\Models\Evaluation;
use Modules\Performance\Models\GoalEvidence;
use Modules\Performance\Models\GoalScore;
use Modules\Performance\Support\ReviewFlow;

/**
 * Records the current reviewer's scores (1–5 per objective) and moves the
 * review on to the next step. Submitted feedback is locked.
 */
final class SubmitReviewAssessment
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @param array<int, array{score: int, note: string}> $answers keyed by goal id */
    public function handle(Organization $organization, Membership $actor, Appraisal $appraisal, array $answers): Appraisal
    {
        return DB::transaction(function () use ($organization, $actor, $appraisal, $answers): Appraisal {
            $locked = Appraisal::query()->where('organization_id', $organization->id)->whereKey($appraisal->id)->with('goals')->lockForUpdate()->firstOrFail();
            if (! ReviewFlow::isActive($locked)) {
                throw ValidationException::withMessages(['answers' => __('This review is not waiting for feedback.')]);
            }
            $goalIds = $locked->goals->pluck('id')->all();
            if (! GoalEvidence::query()->whereIn('goal_id', $goalIds)->exists()) {
                throw ValidationException::withMessages(['answers' => __('Attach evidence before submitting feedback.')]);
            }
            foreach ($locked->goals as $goal) {
                $answer = $answers[$goal->id] ?? null;
                if ($answer === null || trim($answer['note']) === '' || $answer['score'] < 1 || $answer['score'] > 5) {
                    throw ValidationException::withMessages(['answers' => __('Explain each rating using the agreed evidence.')]);
                }
            }

            $perspective = strtolower($locked->phase);
            $index = (int) array_search($locked->phase, ReviewFlow::REVIEWERS, true);
            $evaluation = Evaluation::query()->firstOrCreate(
                ['organization_id' => $organization->id, 'appraisal_id' => $locked->id, 'perspective' => $perspective],
                ['reviewer_id' => ReviewFlow::assignee($locked), 'weight' => ReviewFlow::DEFAULT_WEIGHTS[$index]],
            );
            if ($evaluation->submitted_at !== null) {
                throw ValidationException::withMessages(['answers' => __('This feedback was already submitted.')]);
            }
            foreach ($locked->goals as $goal) {
                GoalScore::create([
                    'organization_id' => $organization->id,
                    'evaluation_id' => $evaluation->id,
                    'goal_id' => $goal->id,
                    'score' => $answers[$goal->id]['score'],
                    'feedback' => trim($answers[$goal->id]['note']),
                ]);
            }
            $evaluation->forceFill(['submitted_at' => now(), 'recorded_by' => $actor->id])->save();
            $locked->forceFill(['phase' => ReviewFlow::next($locked->phase), 'status' => 'in_review'])->save();

            $this->audit->record($organization, $actor, 'performance.feedback.recorded', 'evaluation', $evaluation->id, [
                'appraisal_id' => $locked->id,
                'perspective' => $perspective,
            ]);

            return $locked;
        });
    }
}
