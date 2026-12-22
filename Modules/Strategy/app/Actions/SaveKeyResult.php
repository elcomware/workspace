<?php

namespace Modules\Strategy\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\IndicatorSourcePeriod;
use Modules\Strategy\Models\KeyResult;
use Modules\Strategy\Models\Objective;

final class SaveKeyResult
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param  array{
     *     title: string,
     *     owner_id?: int|null,
     *     metric_type?: string,
     *     unit?: string,
     *     baseline: float|int|string,
     *     target: float|int|string,
     *     current_value?: float|int|string|null,
     *     direction?: string,
     *     method?: string,
     *     confidence?: int|null,
     *     weight?: float|int|string|null,
     *     due_on?: string|null,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, Objective $objective, ?KeyResult $existing, array $data): KeyResult
    {
        $payload = [
            'owner_id' => ! empty($data['owner_id']) ? (int) $data['owner_id'] : $objective->owner_id,
            'title' => trim($data['title']),
            'metric_type' => (string) ($data['metric_type'] ?? 'number'),
            'unit' => trim((string) ($data['unit'] ?? '%')),
            'baseline' => number_format((float) $data['baseline'], 6, '.', ''),
            'target' => number_format((float) $data['target'], 6, '.', ''),
            'current_value' => number_format((float) ($data['current_value'] ?? ($existing !== null ? $existing->current_value : $data['baseline'])), 6, '.', ''),
            'direction' => (string) ($data['direction'] ?? 'increase'),
            'method' => (string) ($data['method'] ?? 'latest'),
            'confidence' => max(0, min(100, (int) ($data['confidence'] ?? 70))),
            'weight' => number_format(max(0.01, (float) ($data['weight'] ?? 1)), 4, '.', ''),
            'due_on' => $data['due_on'] ?? $objective->due_on->toDateString(),
        ];

        if ($existing !== null) {
            $kr = DB::transaction(function () use ($organization, $existing, $payload): KeyResult {
                $locked = KeyResult::query()->where('organization_id', $organization->id)->whereKey($existing->id)->lockForUpdate()->firstOrFail();
                if (($locked->unit !== $payload['unit'] || $locked->direction !== $payload['direction'] || $locked->metric_type !== $payload['metric_type'])
                    && IndicatorSourcePeriod::query()->where('organization_id', $organization->id)->where('key_result_id', $locked->id)->exists()) {
                    throw ValidationException::withMessages(['unit' => __('This result is linked to a reporting source. Create a new result to change its measurement.')]);
                }
                $locked->update($payload);

                return $locked->refresh();
            });
            $event = 'strategy.kr.updated';
        } else {
            $kr = KeyResult::create([
                'organization_id' => $organization->id,
                'objective_id' => $objective->id,
                ...$payload,
            ]);
            $event = 'strategy.kr.created';
        }

        $this->audit->record($organization, $actor, $event, 'key_result', $kr->id, ['title' => $kr->title]);

        return $kr;
    }
}
