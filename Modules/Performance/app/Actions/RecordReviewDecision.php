<?php

namespace Modules\Performance\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Models\Appraisal;
use Modules\Performance\Models\RatingBand;
use Modules\Performance\Models\ReviewDecision;

final class RecordReviewDecision
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * Records a score override preserving previous_score, reason, and optional bonus+currency pair.
     *
     * @param  array{
     *     new_score: string|float|int,
     *     reason: string,
     *     bonus: string|float|int|null,
     *     currency: string|null,
     *     development_plan: string|null,
     *     letter_id: int|null,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, Appraisal $appraisal, array $data): ReviewDecision
    {
        $hasBonus = $data['bonus'] !== null && $data['bonus'] !== '';
        $hasCurrency = $data['currency'] !== null && trim($data['currency']) !== '';
        if ($hasBonus !== $hasCurrency) {
            throw ValidationException::withMessages(['bonus' => __('Bonus amount and currency must both be provided or both omitted.')]);
        }

        return DB::transaction(function () use ($organization, $actor, $appraisal, $data, $hasBonus): ReviewDecision {
            $locked = Appraisal::query()
                ->where('organization_id', $organization->id)
                ->whereKey($appraisal->id)
                ->lockForUpdate()
                ->firstOrFail();

            $newScore = round((float) $data['new_score'], 6);
            $decision = ReviewDecision::create([
                'organization_id' => $organization->id,
                'appraisal_id' => $locked->id,
                'decided_by' => $actor->id,
                'previous_score' => $locked->final_score,
                'new_score' => number_format($newScore, 6, '.', ''),
                'reason' => trim($data['reason']),
                'evidence_id' => null,
                'bonus' => $hasBonus ? number_format((float) $data['bonus'], 4, '.', '') : null,
                'currency' => $hasBonus ? Str::upper(trim((string) $data['currency'])) : null,
                'development_plan' => $data['development_plan'] !== null && trim($data['development_plan']) !== '' ? trim($data['development_plan']) : null,
                'letter_id' => $data['letter_id'],
                'decided_at' => now(),
            ]);

            $band = RatingBand::query()
                ->where('organization_id', $organization->id)
                ->where('cycle_id', $locked->cycle_id)
                ->where('minimum', '<=', $newScore)
                ->where('maximum', '>=', $newScore)
                ->first();

            $locked->forceFill([
                'final_score' => number_format($newScore, 6, '.', ''),
                'band_id' => $band?->id,
                'status' => 'decided',
            ])->save();

            $this->audit->record($organization, $actor, 'performance.decision.recorded', 'review_decision', $decision->id, [
                'appraisal_id' => $locked->id,
                'previous_score' => $decision->previous_score,
                'new_score' => $decision->new_score,
            ]);

            return $decision;
        });
    }
}
