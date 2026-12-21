<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Models\ProjectRisk;

final class RecordProjectRisk
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param  array{owner_id: int, description: string, likelihood: int, impact: int, response: string, status: string}  $data
     */
    public function handle(Organization $organization, Membership $actor, Project $project, array $data): ProjectRisk
    {
        if ($project->organization_id !== $organization->id) {
            abort(404);
        }

        if ($data['likelihood'] < 1 || $data['likelihood'] > 5 || $data['impact'] < 1 || $data['impact'] > 5) {
            throw ValidationException::withMessages(['likelihood' => 'Likelihood and impact must each be between 1 and 5.']);
        }

        if (! Membership::query()->where('organization_id', $organization->id)->whereKey($data['owner_id'])->exists()) {
            throw ValidationException::withMessages(['owner_id' => 'Risk owner must belong to this organisation.']);
        }

        return DB::transaction(function () use ($organization, $actor, $project, $data): ProjectRisk {
            $risk = ProjectRisk::create([
                'organization_id' => $organization->id,
                'project_id' => $project->id,
                'owner_id' => $data['owner_id'],
                'description' => trim($data['description']),
                'likelihood' => $data['likelihood'],
                'impact' => $data['impact'],
                'response' => trim($data['response']),
                'status' => trim($data['status']),
            ]);

            $this->audit->record($organization, $actor, 'delivery.risk.recorded', 'project_risk', $risk->id, [
                'project_id' => $project->id,
                'score' => $risk->likelihood * $risk->impact,
            ]);

            return $risk;
        });
    }
}
