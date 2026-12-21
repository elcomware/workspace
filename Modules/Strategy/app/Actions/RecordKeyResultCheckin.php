<?php

namespace Modules\Strategy\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Media\MediaAssets;
use App\Models\Membership;
use App\Models\Organization;
use Modules\Strategy\Models\KeyResult;
use Modules\Strategy\Models\KeyResultCheckin;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Services\KpiCalculator;

final class RecordKeyResultCheckin
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly KpiCalculator $calculator,
        private readonly MediaAssets $media,
    ) {}

    /**
     * @param  array{
     *     observed_on: string,
     *     value: float|int|string,
     *     confidence: int,
     *     comment?: string|null,
     *     evidence_asset_id?: int|null,
     *     evidence_title?: string|null,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, KeyResult $kr, array $data): KeyResultCheckin
    {
        $assetId = ! empty($data['evidence_asset_id']) ? (int) $data['evidence_asset_id'] : null;
        $assetTitle = isset($data['evidence_title']) ? trim((string) $data['evidence_title']) ?: null : null;
        if ($assetId !== null && ! $this->media->exists($organization->id, $assetId)) {
            $assetId = null;
            $assetTitle = null;
        }

        $value = (float) $data['value'];
        $confidence = max(0, min(100, (int) $data['confidence']));

        $checkin = KeyResultCheckin::create([
            'organization_id' => $organization->id,
            'key_result_id' => $kr->id,
            'recorded_by' => $actor->id,
            'observed_on' => $data['observed_on'],
            'value' => number_format($value, 6, '.', ''),
            'confidence' => $confidence,
            'comment' => isset($data['comment']) ? trim((string) $data['comment']) ?: null : null,
            'evidence_asset_id' => $assetId,
            'evidence_title' => $assetTitle,
        ]);

        // Update the KR's current value & confidence and roll up parent objective status.
        $kr->update([
            'current_value' => number_format($value, 6, '.', ''),
            'confidence' => $confidence,
        ]);

        $this->rollupObjective($organization->id, $kr->objective_id);

        $this->audit->record($organization, $actor, 'strategy.kr.checked_in', 'key_result', $kr->id, [
            'value' => $value,
            'confidence' => $confidence,
            'date' => $data['observed_on'],
        ]);

        return $checkin;
    }

    private function rollupObjective(int $organizationId, int $objectiveId): void
    {
        $objective = Objective::query()->where('organization_id', $organizationId)->find($objectiveId);
        if (! $objective instanceof Objective) {
            return;
        }
        $krs = KeyResult::query()->where('organization_id', $organizationId)->where('objective_id', $objectiveId)->get();
        if ($krs->isEmpty()) {
            return;
        }

        $weighted = [];
        $confSum = 0;
        foreach ($krs as $row) {
            $weighted[] = [
                'progress' => $this->calculator->keyResultProgress(
                    $row->direction,
                    (float) $row->baseline,
                    (float) $row->target,
                    (float) $row->current_value,
                    $row->metric_type,
                ),
                'weight' => (float) $row->weight,
            ];
            $confSum += $row->confidence;
        }

        $avgProgress = $this->calculator->objectiveProgress($weighted);
        $avgConf = (int) round($confSum / $krs->count());
        $status = match (true) {
            $avgProgress >= 95.0 => 'achieved',
            $avgProgress >= 65.0 && $avgConf >= 60 => 'on_track',
            $avgProgress >= 40.0 || $avgConf >= 40 => 'at_risk',
            default => 'off_track',
        };

        $objective->update(['confidence' => $avgConf, 'status' => $status]);
    }
}
