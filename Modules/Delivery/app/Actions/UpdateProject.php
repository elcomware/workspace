<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Portal\PortalGrants;
use App\Contracts\Sales\ClientAccounts;
use App\Contracts\Support\ClientSupport;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Models\Task;
use Modules\Delivery\Services\Contracts\DeliveryClientContextLock;

/** Edits a project's details from the delivery desk (v11 "Edit project"). */
final class UpdateProject
{
    public const array STAGES = ['Discover', 'Develop', 'Deploy', 'Complete'];

    public function __construct(
        private readonly AuditTrail $audit,
        private readonly ClientAccounts $accounts,
        private readonly PortalGrants $portal,
        private readonly ClientSupport $support,
    ) {}

    /**
     * @param  array{name: string, account_id: int, manager_id: int, ends: string|null, stage: string, description: string|null}  $data
     */
    public function handle(Organization $organization, Membership $actor, Project $project, array $data): Project
    {
        return DB::transaction(function () use ($organization, $actor, $project, $data): Project {
            $project = Project::query()->where('organization_id', $organization->id)->whereKey($project->id)->lockForUpdate()->firstOrFail();

            if (! $this->accounts->exists($organization->id, $data['account_id'])) {
                throw ValidationException::withMessages(['account_id' => 'Selected client does not belong to this organisation.']);
            }
            if (! Membership::query()->where('organization_id', $organization->id)->whereKey($data['manager_id'])->exists()) {
                throw ValidationException::withMessages(['manager_id' => 'Selected project lead must belong to this organisation.']);
            }
            if ($data['stage'] === 'Complete' && $project->stage !== 'Complete') {
                $open = Task::query()->where('project_id', $project->id)->whereNull('done_at')->exists();
                if ($open) {
                    throw ValidationException::withMessages(['stage' => 'Resolve outstanding tasks before handover.']);
                }
            }
            $ends = $data['ends'] !== null && trim($data['ends']) !== '' ? Carbon::parse($data['ends'])->toDateString() : null;
            if ($ends !== null && $ends < $project->starts->toDateString()) {
                throw ValidationException::withMessages(['ends' => 'Delivery date must be on or after the project start.']);
            }

            if ($data['account_id'] !== $project->account_id && (! DeliveryClientContextLock::supportsCurrentTransaction() || ! $this->confirmsNoClientHistory($project))) {
                throw ValidationException::withMessages(['account_id' => __('Client history cannot be transferred. Create a new project for the other client.')]);
            }
            if ($ends !== $project->ends?->toDateString() && DB::table('project_charters')->where('project_id', $project->id)->exists()) {
                throw ValidationException::withMessages(['ends' => 'Use a change request to adjust the agreed delivery date.']);
            }

            $project->forceFill([
                'name' => trim($data['name']),
                'account_id' => $data['account_id'],
                'manager_id' => $data['manager_id'],
                'ends' => $ends,
                'stage' => $data['stage'],
                'status' => match ($data['stage']) {
                    'Complete' => 'completed',
                    'Discover' => $project->status === 'active' ? 'active' : 'planning',
                    default => 'active',
                },
                'description' => $data['description'] !== null && trim($data['description']) !== '' ? trim($data['description']) : null,
            ])->save();

            $this->audit->record($organization, $actor, 'delivery.project.updated', 'project', $project->id, [
                'stage' => $project->stage,
                'manager_id' => $project->manager_id,
            ]);

            return $project;
        });
    }

    private function confirmsNoClientHistory(Project $project): bool
    {
        return ! $project->client_access
            && $this->portal->confirmsNoProjectClientHistory($project->organization_id, $project->id)
            && $this->support->confirmsNoProjectClientHistory($project->organization_id, $project->id)
            && ! DB::table('project_client_posts')->where('project_id', $project->id)->exists()
            && ! DB::table('phase_gates')->where('project_id', $project->id)->where('shared', true)->exists()
            && ! DB::table('project_milestones')->where('project_id', $project->id)->where('shared', true)->exists()
            && ! DB::table('deliverables')->where('organization_id', $project->organization_id)->where('project_id', $project->id)->exists()
            && ! DB::table('delivery_records')->where('project_id', $project->id)->where('shared', true)->exists()
            && ! DB::table('delivery_record_history')->whereIn('record_id', DB::table('delivery_records')->where('project_id', $project->id)->select('id'))->where('snapshot->shared', true)->exists();
    }
}
