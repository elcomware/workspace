<?php

namespace Modules\Strategy\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Access\OrganizationUnits;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Models\StrategyPerspective;
use Modules\Strategy\Services\IndicatorMetricGuard;

/**
 * Creates or updates a Balanced Scorecard / OKR objective with perspective,
 * alignment parent, period, level, team, confidence, and status. Keeps the
 * legacy `pillar` column within ('people','process','purpose') for PostgreSQL.
 */
final class SaveObjectiveOkr
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly OrganizationUnits $units,
        private readonly IndicatorMetricGuard $guard,
    ) {}

    /**
     * @param  array{
     *     plan_id: int,
     *     title: string,
     *     description?: string|null,
     *     perspective_id?: int|null,
     *     unit_id: int,
     *     owner_id: int,
     *     parent_id?: int|null,
     *     period?: string|null,
     *     year?: int|null,
     *     level?: string|null,
     *     team_name?: string|null,
     *     confidence?: int|null,
     *     status?: string|null,
     *     due_on?: string|null,
     *     weight?: float|int|string|null,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, ?Objective $existing, array $data): Objective
    {
        $plan = StrategicPlan::query()->where('organization_id', $organization->id)->findOrFail($data['plan_id']);
        $unitIds = array_map(static fn ($u): int => $u->id, $this->units->forOrganization($organization->id));
        if (! in_array($data['unit_id'], $unitIds, true)) {
            throw ValidationException::withMessages(['unit_id' => 'Choose a business unit in this organisation.']);
        }

        $ownerExists = Membership::query()
            ->where('organization_id', $organization->id)
            ->where('id', $data['owner_id'])
            ->exists();
        if (! $ownerExists) {
            throw ValidationException::withMessages(['owner_id' => 'Choose an active member in this organisation.']);
        }

        $perspective = null;
        if (! empty($data['perspective_id'])) {
            $perspective = StrategyPerspective::query()
                ->where('organization_id', $organization->id)
                ->where('plan_id', $plan->id)
                ->findOrFail($data['perspective_id']);
        }

        $parentId = ! empty($data['parent_id']) ? (int) $data['parent_id'] : null;
        if ($parentId !== null) {
            if ($existing !== null && $parentId === $existing->id) {
                throw ValidationException::withMessages(['parent_id' => 'An objective cannot align under itself.']);
            }
            $parent = Objective::query()->where('organization_id', $organization->id)->findOrFail($parentId);
            // Walk ancestors to prevent alignment cycles.
            if ($existing !== null) {
                $cursor = $parent->parent_id;
                $guard = 0;
                while ($cursor !== null && $guard++ < 32) {
                    if ($cursor === $existing->id) {
                        throw ValidationException::withMessages(['parent_id' => 'That parent creates an alignment cycle.']);
                    }
                    $cursor = Objective::query()->where('organization_id', $organization->id)->where('id', $cursor)->value('parent_id');
                }
            }
        }

        $year = (int) ($data['year'] ?? $plan->starts->format('Y'));
        $annual = AnnualPlan::query()->firstOrCreate(
            ['organization_id' => $organization->id, 'plan_id' => $plan->id, 'year' => $year, 'unit_id' => $data['unit_id']],
            ['owner_id' => $actor->id],
        );

        $pillar = match (strtolower((string) ($perspective->code ?? ''))) {
            'learning', 'people', 'growth' => 'people',
            'process', 'internal', 'internal_process' => 'process',
            default => 'purpose',
        };

        $payload = [
            'annual_plan_id' => $annual->id,
            'parent_id' => $parentId,
            'perspective_id' => $perspective?->id,
            'pillar' => $pillar,
            'title' => trim($data['title']),
            'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
            'owner_id' => $data['owner_id'],
            'weight' => number_format((float) ($data['weight'] ?? 100), 4, '.', ''),
            'due_on' => $data['due_on'] ?? $year.'-12-31',
            'period' => (string) ($data['period'] ?? 'FY'.$year),
            'level' => (string) ($data['level'] ?? 'company'),
            'team_name' => isset($data['team_name']) ? trim((string) $data['team_name']) ?: null : null,
            'confidence' => max(0, min(100, (int) ($data['confidence'] ?? 70))),
            'status' => (string) ($data['status'] ?? 'on_track'),
        ];

        if ($existing !== null) {
            $objective = DB::transaction(function () use ($organization, $existing, $payload): Objective {
                $indicators = Indicator::query()->where('organization_id', $organization->id)->where('objective_id', $existing->id)->orderBy('id')->lockForUpdate()->get();
                $current = $existing->refresh();
                $moved = false;
                foreach (['annual_plan_id', 'pillar', 'parent_id', 'perspective_id', 'period', 'level', 'team_name'] as $attribute) {
                    if ((string) $current->getAttribute($attribute) !== (string) $payload[$attribute]) {
                        $moved = true;
                        break;
                    }
                }
                if ($moved) {
                    foreach ($indicators as $indicator) {
                        $this->guard->ensureUnchanged($indicator, [], true);
                    }
                }
                $current->update($payload);

                return $current->refresh();
            });
            $action = 'strategy.objective.updated';
        } else {
            $objective = Objective::create([
                'organization_id' => $organization->id,
                ...$payload,
            ]);
            $action = 'strategy.objective.created';
        }

        $this->audit->record($organization, $actor, $action, 'objective', $objective->id, ['title' => $objective->title]);

        return $objective;
    }
}
