<?php

namespace Modules\Strategy\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\Objective;

final class CreateObjective
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** @param array{annual_plan_id: int, parent_id: int|null, pillar: string, title: string, weight: string|float|int, due_on: string} $data */
    public function handle(Organization $organization, Membership $actor, array $data): Objective
    {
        if (! AnnualPlan::query()->where('organization_id', $organization->id)->whereKey($data['annual_plan_id'])->exists()) {
            throw ValidationException::withMessages(['annual_plan_id' => 'Selected annual plan does not belong to this organisation.']);
        }
        if ($data['parent_id'] !== null && ! Objective::query()->where('organization_id', $organization->id)->whereKey($data['parent_id'])->exists()) {
            throw ValidationException::withMessages(['parent_id' => 'Parent objective does not belong to this organisation.']);
        }

        $pillar = strtolower(trim($data['pillar']));
        if (! in_array($pillar, ['people', 'process', 'purpose'], true)) {
            throw ValidationException::withMessages(['pillar' => 'Pillar must be people, process, or purpose.']);
        }

        $weight = (float) $data['weight'];
        if ($weight < 0 || $weight > 100) {
            throw ValidationException::withMessages(['weight' => 'Weight must be between 0 and 100.']);
        }

        return DB::transaction(function () use ($organization, $actor, $data, $pillar, $weight): Objective {
            $obj = Objective::create([
                'organization_id' => $organization->id,
                'annual_plan_id' => $data['annual_plan_id'],
                'parent_id' => $data['parent_id'],
                'pillar' => $pillar,
                'title' => trim($data['title']),
                'owner_id' => $actor->id,
                'weight' => number_format($weight, 4, '.', ''),
                'due_on' => Carbon::parse($data['due_on'])->toDateString(),
            ]);

            $this->audit->record($organization, $actor, 'strategy.objective.created', 'objective', $obj->id, [
                'pillar' => $pillar,
                'title' => $obj->title,
            ]);

            return $obj;
        });
    }
}
