<?php

namespace Modules\Strategy\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\ObjectiveLink;
use Modules\Strategy\Models\StrategicPlan;

final class SaveObjectiveLink
{
    public function __construct(private readonly AuditTrail $audit) {}

    public function create(Organization $organization, Membership $actor, StrategicPlan $plan, int $fromId, int $toId, ?string $label = null): ObjectiveLink
    {
        if ($fromId === $toId) {
            throw ValidationException::withMessages(['to_objective_id' => 'Choose two different objectives to connect.']);
        }
        Objective::query()->where('organization_id', $organization->id)->findOrFail($fromId);
        Objective::query()->where('organization_id', $organization->id)->findOrFail($toId);

        // Cycle check: if $fromId is already reachable from $toId, reject.
        $visited = [];
        $queue = [$toId];
        while ($queue !== []) {
            $cur = array_shift($queue);
            if ($cur === $fromId) {
                throw ValidationException::withMessages(['to_objective_id' => 'That link would create a circular cause-effect loop.']);
            }
            if (isset($visited[$cur])) {
                continue;
            }
            $visited[$cur] = true;
            $next = ObjectiveLink::query()
                ->where('organization_id', $organization->id)
                ->where('plan_id', $plan->id)
                ->where('from_objective_id', $cur)
                ->pluck('to_objective_id')
                ->all();
            foreach ($next as $n) {
                $queue[] = (int) $n;
            }
        }

        $link = ObjectiveLink::query()->updateOrCreate(
            ['organization_id' => $organization->id, 'from_objective_id' => $fromId, 'to_objective_id' => $toId],
            ['plan_id' => $plan->id, 'label' => $label !== null ? trim($label) ?: null : null],
        );

        $this->audit->record($organization, $actor, 'strategy.link.saved', 'objective_link', $link->id, ['from' => $fromId, 'to' => $toId]);

        return $link;
    }

    public function delete(Organization $organization, Membership $actor, ObjectiveLink $link): void
    {
        $id = $link->id;
        $link->delete();
        $this->audit->record($organization, $actor, 'strategy.link.deleted', 'objective_link', $id, []);
    }
}
