<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Project;

final class DecideGate
{
    public function __construct(private AuditTrail $audit) {}

    /** @param array<string,mixed> $data */
    public function handle(Organization $org, Membership $actor, Project $project, array $data): void
    {
        DB::transaction(function () use ($org, $actor, $project, $data) {
            $locked = Project::query()->where('organization_id', $org->id)->lockForUpdate()->findOrFail($project->id);
            $gate = DB::table('phase_gates')->where('project_id', $locked->id)->where('phase_id', $data['phase_id'])->orderByDesc('revision')->lockForUpdate()->firstOrFail();
            if ($locked->stage === 'Complete' || $gate->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'Project closed or gate updated. Reload before deciding.']);
            }
            $decision = $data['decision'];
            if (str_starts_with($decision ?? '', 'Go') && $gate->approval && $gate->response !== 'Approved') {
                throw ValidationException::withMessages(['decision' => 'Obtain client approval before proceeding.']);
            }
            self::check($locked, json_decode($gate->checks, true, 512, JSON_THROW_ON_ERROR), $decision);
            $conditions = $decision === null ? null : ($data['conditions'] ?? null);
            DB::table('phase_gates')->where('id', $gate->id)->update(['decision' => $decision, 'conditions' => $conditions, 'decided_by' => $actor->id, 'decided_at' => now()]);
            $this->audit->record($org, $actor, 'delivery.gate.decided', 'phase_gate', $gate->id, ['revision' => $gate->revision, 'previous' => $gate->decision, 'decision' => $decision, 'conditions' => $conditions]);
        });
    }

    /** @param list<int> $ids */
    public static function check(Project $project, array $ids, ?string $decision): void
    {
        $checks = DB::table('delivery_records')->where('project_id', $project->id)->whereIn('id', $ids)->lockForUpdate()->pluck('status');
        if ($checks->count() !== count($ids) || (str_starts_with($decision ?? '', 'Go') && $checks->diff(['Done', 'Verified', 'Closed', 'Approved'])->isNotEmpty())) {
            throw ValidationException::withMessages(['checks' => 'Finish all selected checks before a Go decision.']);
        }
    }
}
