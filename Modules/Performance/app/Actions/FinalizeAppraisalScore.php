<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\Appraisal;
use Modules\Performance\Models\RatingBand;

final class FinalizeAppraisalScore
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * Requires evaluation weights to sum to 100 and goal weights to sum to 100.
     * Computes weighted final_score and assigns matching RatingBand.
     */
    public function handle(Organization $organization, Membership $actor, Appraisal $appraisal): Appraisal
    {
        return DB::transaction(function () use ($organization, $actor, $appraisal): Appraisal {
            $locked = Appraisal::query()
                ->where('organization_id', $organization->id)
                ->whereKey($appraisal->id)
                ->with(['goals', 'evaluations.scores'])
                ->lockForUpdate()
                ->firstOrFail();

            $goalWeightSum = round((float) $locked->goals->sum(fn ($g): float => (float) $g->weight), 4);
            if ($locked->goals->isEmpty() || abs($goalWeightSum - 100.0) > 0.01) {
                throw ValidationException::withMessages(['goals' => __('Employee goal weights must total 100 (got :total).', ['total' => $goalWeightSum])]);
            }

            $evalWeightSum = round((float) $locked->evaluations->sum(fn ($e): float => (float) $e->weight), 4);
            if ($locked->evaluations->isEmpty() || abs($evalWeightSum - 100.0) > 0.01) {
                throw ValidationException::withMessages(['evaluations' => __('Evaluation reviewer weights must total 100 (got :total).', ['total' => $evalWeightSum])]);
            }

            $goalWeights = [];
            foreach ($locked->goals as $g) {
                $goalWeights[$g->id] = (float) $g->weight;
            }

            $finalScore = 0.0;
            foreach ($locked->evaluations as $evaluation) {
                $evalWeightedScore = 0.0;
                foreach ($evaluation->scores as $gs) {
                    $gWeight = $goalWeights[$gs->goal_id] ?? 0.0;
                    $evalWeightedScore += ((float) $gs->score) * ($gWeight / 100.0);
                }
                $finalScore += $evalWeightedScore * ((float) $evaluation->weight / 100.0);
            }

            $finalScore = round($finalScore, 6);
            $band = RatingBand::query()
                ->where('organization_id', $organization->id)
                ->where('cycle_id', $locked->cycle_id)
                ->where('minimum', '<=', $finalScore)
                ->where('maximum', '>=', $finalScore)
                ->first();

            $locked->forceFill([
                'final_score' => number_format($finalScore, 6, '.', ''),
                'band_id' => $band?->id,
                'status' => 'scored',
            ])->save();

            $this->audit->record($organization, $actor, 'performance.appraisal.scored', 'appraisal', $locked->id, [
                'final_score' => $finalScore,
                'band_id' => $band?->id,
            ]);

            return $locked;
        });
    }
}
