<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Models\ProjectBaseline;

final class CreateBaseline
{
    public function __construct(private readonly AuditTrail $audit) {}

    /**
     * @param  array{
     *     budget: string|float|int,
     *     target_finish: string,
     *     quality_target: string|float|int,
     * }  $data
     */
    public function handle(Organization $organization, Membership $actor, Project $project, array $data): ProjectBaseline
    {
        if ($project->organization_id !== $organization->id) {
            abort(404);
        }

        $quality = (float) $data['quality_target'];
        if ($quality < 0 || $quality > 100) {
            throw ValidationException::withMessages(['quality_target' => 'Quality target must be between 0 and 100.']);
        }

        return DB::transaction(function () use ($organization, $actor, $project, $data, $quality): ProjectBaseline {
            Project::query()->whereKey($project->id)->lockForUpdate()->firstOrFail();
            $maxRev = ProjectBaseline::query()
                ->where('organization_id', $organization->id)
                ->where('project_id', $project->id)
                ->max('revision');

            $revision = (is_numeric($maxRev) ? (int) $maxRev : 0) + 1;

            $baseline = ProjectBaseline::create([
                'organization_id' => $organization->id,
                'project_id' => $project->id,
                'revision' => $revision,
                'budget' => number_format((float) $data['budget'], 4, '.', ''),
                'target_finish' => Carbon::parse($data['target_finish'])->toDateString(),
                'quality_target' => number_format($quality, 4, '.', ''),
                'approval_id' => null,
            ]);

            $this->audit->record($organization, $actor, 'delivery.baseline.created', 'project_baseline', $baseline->id, [
                'project_id' => $project->id,
                'revision' => $revision,
            ]);

            return $baseline;
        });
    }
}
