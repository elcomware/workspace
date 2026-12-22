<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\Appraisal;
use Modules\Performance\Models\ReviewDecision;
use Modules\Performance\Services\ReviewScores;

/**
 * Releases (or revises) the annual result after moderation. Earlier
 * decisions are kept as history.
 */
final class ReleaseReviewResult
{
    public function __construct(private readonly AuditTrail $audit, private readonly ReviewScores $scores) {}

    /** @param array{level: int, reason: string, reference: string, bonus: float, leave: float, next: string, message: string} $data */
    public function handle(Organization $organization, Membership $actor, Appraisal $appraisal, array $data): ReviewDecision
    {
        return DB::transaction(function () use ($organization, $actor, $appraisal, $data): ReviewDecision {
            $locked = Appraisal::query()->where('organization_id', $organization->id)->whereKey($appraisal->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->phase, ['Moderation', 'Released', 'Acknowledged'], true)) {
                throw ValidationException::withMessages(['level' => __('All three assessments are needed before a decision.')]);
            }
            $weighted = $this->scores->weighted($locked);
            if ($weighted === null) {
                throw ValidationException::withMessages(['level' => __('All three assessments are needed before a decision.')]);
            }

            $decision = ReviewDecision::create([
                'organization_id' => $organization->id,
                'appraisal_id' => $locked->id,
                'decided_by' => $actor->id,
                'previous_score' => $locked->final_score,
                'new_score' => number_format($weighted, 6, '.', ''),
                'reason' => trim($data['reason']),
                'evidence_id' => null,
                'bonus' => number_format($data['bonus'], 4, '.', ''),
                'currency' => $organization->currency,
                'development_plan' => trim($data['next']),
                'letter_id' => null,
                'decided_at' => now(),
                'level' => $data['level'],
                'leave_days' => $data['leave'],
                'reference' => trim($data['reference']),
                'message' => trim($data['message']),
            ]);

            $locked->forceFill([
                'final_score' => number_format($weighted, 6, '.', ''),
                'phase' => 'Released',
                'status' => 'decided',
                'acknowledged_at' => null,
            ])->save();

            $this->audit->record($organization, $actor, 'performance.result.released', 'review_decision', $decision->id, [
                'appraisal_id' => $locked->id,
                'level' => $data['level'],
            ]);

            return $decision;
        });
    }
}
