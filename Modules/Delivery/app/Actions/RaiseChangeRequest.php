<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\Approvals;
use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Delivery\Models\ChangeRequest;
use Modules\Delivery\Models\Project;

final class RaiseChangeRequest
{
    public function __construct(
        private readonly AuditTrail $audit,
        private readonly Approvals $approvals,
    ) {}

    /**
     * @param  array{details: string, cost_delta: string|float|int, days_delta: int}  $data
     */
    public function handle(Organization $organization, Membership $actor, Project $project, array $data): ChangeRequest
    {
        if ($project->organization_id !== $organization->id) {
            abort(404);
        }

        return DB::transaction(function () use ($organization, $actor, $project, $data): ChangeRequest {
            $approvalId = $this->approvals->open($organization, $actor, Str::limit('Change request on '.$project->code.': '.$data['details'], 180, ''));

            $change = ChangeRequest::create([
                'organization_id' => $organization->id,
                'project_id' => $project->id,
                'raised_by' => $actor->id,
                'details' => trim($data['details']),
                'cost_delta' => number_format((float) $data['cost_delta'], 4, '.', ''),
                'days_delta' => $data['days_delta'],
                'approval_id' => $approvalId,
            ]);

            $this->audit->record($organization, $actor, 'delivery.change_request.raised', 'change_request', $change->id, [
                'project_id' => $project->id,
                'approval_id' => $approvalId,
                'cost_delta' => $change->cost_delta,
                'days_delta' => $change->days_delta,
            ]);

            return $change;
        });
    }
}
