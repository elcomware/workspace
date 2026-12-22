<?php

namespace Modules\Strategy\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Services\IndicatorMetricGuard;

final class SaveKpi
{
    public function __construct(private readonly AuditTrail $audit, private readonly IndicatorMetricGuard $guard) {}

    /**
     * @param  array{
     *     objective_id: int,
     *     parent_indicator_id?: int|null,
     *     owner_id?: int|null,
     *     name: string,
     *     definition?: string|null,
     *     formula?: string|null,
     *     unit: string,
     *     cadence: string,
     *     direction: string,
     *     method: string,
     *     baseline: float|int|string,
     *     target: float|int|string,
     *     threshold_green?: float|int|string|null,
     *     threshold_amber?: float|int|string|null,
     *     threshold_red?: float|int|string|null,
     *     quarterly_targets?: array<string, float|int|null>|null,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, ?Indicator $existing, array $data): Indicator
    {
        $objective = Objective::query()->where('organization_id', $organization->id)->findOrFail($data['objective_id']);
        $parentId = ! empty($data['parent_indicator_id']) ? (int) $data['parent_indicator_id'] : null;
        if ($parentId !== null) {
            if ($existing !== null && $parentId === $existing->id) {
                throw ValidationException::withMessages(['parent_indicator_id' => 'A KPI cannot link under itself.']);
            }
            Indicator::query()->where('organization_id', $organization->id)->findOrFail($parentId);
        }

        $num = static fn (mixed $v): ?string => $v === null || $v === '' ? null : number_format((float) $v, 6, '.', '');

        $payload = [
            'objective_id' => $objective->id,
            'parent_indicator_id' => $parentId,
            'owner_id' => ! empty($data['owner_id']) ? (int) $data['owner_id'] : $objective->owner_id,
            'name' => trim($data['name']),
            'definition' => isset($data['definition']) ? trim((string) $data['definition']) ?: null : null,
            'formula' => isset($data['formula']) ? trim((string) $data['formula']) ?: null : null,
            'unit' => trim($data['unit']),
            'cadence' => $data['cadence'],
            'direction' => $data['direction'],
            'method' => $data['method'],
            'baseline' => number_format((float) $data['baseline'], 6, '.', ''),
            'target' => number_format((float) $data['target'], 6, '.', ''),
            'threshold_green' => $num($data['threshold_green'] ?? null),
            'threshold_amber' => $num($data['threshold_amber'] ?? null),
            'threshold_red' => $num($data['threshold_red'] ?? null),
            'quarterly_targets' => $data['quarterly_targets'] ?? null,
        ];

        if ($existing !== null) {
            $kpi = DB::transaction(function () use ($organization, $existing, $payload): Indicator {
                $locked = Indicator::query()->where('organization_id', $organization->id)->whereKey($existing->id)->lockForUpdate()->firstOrFail();
                $this->guard->ensureUnchanged($locked, $payload);
                $locked->update($payload);

                return $locked->refresh();
            });
            $action = 'strategy.kpi.updated';
        } else {
            $kpi = Indicator::create(['organization_id' => $organization->id, ...$payload]);
            $action = 'strategy.kpi.created';
        }

        $this->audit->record($organization, $actor, $action, 'indicator', $kpi->id, ['name' => $kpi->name]);

        return $kpi;
    }
}
