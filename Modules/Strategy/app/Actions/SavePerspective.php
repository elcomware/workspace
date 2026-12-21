<?php

namespace Modules\Strategy\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Str;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Models\StrategyPerspective;

final class SavePerspective
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param  array{name: string, description?: string|null, color_token?: string, position?: int}  $data
     */
    public function handle(Organization $organization, Membership $actor, StrategicPlan $plan, ?StrategyPerspective $existing, array $data): StrategyPerspective
    {
        if ($existing !== null) {
            $existing->update([
                'name' => trim($data['name']),
                'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
                'color_token' => (string) ($data['color_token'] ?? $existing->color_token),
                'position' => (int) ($data['position'] ?? $existing->position),
            ]);
            $perspective = $existing->refresh();
        } else {
            $code = Str::slug($data['name'], '_');
            $nextPos = (int) StrategyPerspective::query()->where('plan_id', $plan->id)->max('position') + 1;
            $perspective = StrategyPerspective::query()->updateOrCreate(
                ['organization_id' => $organization->id, 'plan_id' => $plan->id, 'code' => substr($code, 0, 32)],
                [
                    'name' => trim($data['name']),
                    'description' => isset($data['description']) ? trim((string) $data['description']) ?: null : null,
                    'color_token' => (string) ($data['color_token'] ?? '--chart-1'),
                    'position' => (int) ($data['position'] ?? $nextPos),
                ],
            );
        }

        $this->audit->record($organization, $actor, 'strategy.perspective.saved', 'strategy_perspective', $perspective->id, ['name' => $perspective->name]);

        return $perspective;
    }
}
