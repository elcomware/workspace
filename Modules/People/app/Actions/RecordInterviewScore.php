<?php

namespace Modules\People\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\People\Models\Criterion;
use Modules\People\Models\Interview;
use Modules\People\Models\InterviewScore;

final class RecordInterviewScore
{
    public function handle(
        Organization $organization,
        Membership $reviewer,
        Interview $interview,
        Criterion $criterion,
        string|float|int $score,
        ?string $notes = null,
    ): InterviewScore {
        if ($interview->organization_id !== $organization->id || $criterion->organization_id !== $organization->id) {
            abort(404);
        }

        $scoreFloat = (float) $score;
        if ($scoreFloat < 0 || $scoreFloat > (float) $criterion->max_score) {
            throw ValidationException::withMessages(['score' => 'Score must be between 0 and the criterion maximum.']);
        }

        return InterviewScore::query()->updateOrCreate(
            [
                'organization_id' => $organization->id,
                'interview_id' => $interview->id,
                'criterion_id' => $criterion->id,
                'reviewer_id' => $reviewer->id,
            ],
            [
                'score' => number_format($scoreFloat, 6, '.', ''),
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
            ],
        );
    }
}
