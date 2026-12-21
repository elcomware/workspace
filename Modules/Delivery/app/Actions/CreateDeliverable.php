<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Catalogue\OfferOutputs;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Deliverable;
use Modules\Delivery\Models\Project;

final class CreateDeliverable
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly OfferOutputs $outputs,
    ) {}

    /**
     * @param  array{output_id: int|null, title: string, due_on: string, status: string}  $data
     */
    public function handle(Organization $organization, Membership $actor, Project $project, array $data): Deliverable
    {
        if ($project->organization_id !== $organization->id) {
            abort(404);
        }

        if ($data['output_id'] !== null && ! $this->outputs->exists($organization->id, $data['output_id'])) {
            throw ValidationException::withMessages(['output_id' => 'Selected catalogue output does not belong to this organisation.']);
        }

        return DB::transaction(function () use ($organization, $actor, $project, $data): Deliverable {
            $deliverable = Deliverable::create([
                'organization_id' => $organization->id,
                'project_id' => $project->id,
                'output_id' => $data['output_id'],
                'title' => trim($data['title']),
                'due_on' => Carbon::parse($data['due_on'])->toDateString(),
                'status' => trim($data['status']),
            ]);

            $this->audit->record($organization, $actor, 'delivery.deliverable.created', 'deliverable', $deliverable->id, [
                'project_id' => $project->id,
                'title' => $deliverable->title,
            ]);

            return $deliverable;
        });
    }
}
