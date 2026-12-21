<?php

namespace Modules\Performance\Services;

use Modules\Performance\Models\Appraisal;
use Modules\Performance\Models\Evaluation;

/**
 * Scores on the 1–5 scale: each reviewer's score is the weight-averaged
 * objective rating, the combined result weights the three reviewers.
 */
final class ReviewScores
{
    public function reviewer(Appraisal $appraisal, Evaluation $evaluation): float
    {
        $weights = $appraisal->goals->mapWithKeys(fn ($g): array => [$g->id => (float) $g->weight]);

        return $evaluation->scores->sum(fn ($s): float => (float) $s->score * ($weights[$s->goal_id] ?? 0.0)) / 100;
    }

    public function weighted(Appraisal $appraisal): ?float
    {
        $appraisal->loadMissing(['goals', 'evaluations.scores']);
        $submitted = $appraisal->evaluations->whereNotNull('submitted_at');
        if ($submitted->count() !== 3) {
            return null;
        }

        return $submitted->sum(fn (Evaluation $e): float => $this->reviewer($appraisal, $e) * (float) $e->weight) / 100;
    }
}
