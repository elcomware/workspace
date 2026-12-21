<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Access\AuditTrail;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Services\GateItems;

final class ReviseGate
{
    /** @param array<string,mixed> $data */
    public function handle(Organization $org, Membership $actor, Project $project, array $data): void
    {
        DB::transaction(function () use ($org, $actor, $project, $data) {
            $locked = Project::query()->where('organization_id', $org->id)->lockForUpdate()->findOrFail($project->id);
            $scope = ['organization_id' => $org->id, 'project_id' => $locked->id];
            $phases = DB::table('project_phases')->where($scope);
            $phase = isset($data['phase_id']) ? (clone $phases)->where('id', $data['phase_id'])->value('id') : null;
            abort_if(isset($data['phase_id']) && ! $phase, 404);
            $gates = DB::table('phase_gates')->where($scope)->where('phase_id', $phase);
            $previous = (clone $gates)->orderByDesc('revision')->lockForUpdate()->first();
            $latest = $previous->revision ?? 0;
            if ($locked->stage === 'Complete' || $latest !== (int) $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'Project closed or gate updated. Reload before editing.']);
            }
            if ((clone $gates)->where('response', 'Approved')->exists()) {
                $change = DB::table('change_requests')->where($scope)->where('decision', 'Approved')->where('id', $data['change_id'] ?? 0)->value('id');
                if (! $change || (clone $gates)->where('change_id', $change)->exists()) {
                    throw ValidationException::withMessages(['change_id' => 'Select an unused approved change for this agreed phase.']);
                }
            } else {
                $data['change_id'] = null;
            }
            // A scope revision never carries a decision or client response forward.
            DecideGate::check($locked, $data['checks'], null);
            $data['items'] = GateItems::revision($data['items'], $previous);
            if ($data['approval'] && ! $data['shared']) {
                throw ValidationException::withMessages(['shared' => 'Share the gate before requesting approval.']);
            }
            $dates = Arr::only($data, ['name', 'starts', 'ends']);
            $ids = (clone $phases)->orderBy('position')->pluck('id')->reject(fn ($id) => $id === $phase)->values()->all();
            $position = min((int) $data['position'], count($ids) + 1);
            $phases->update(['position' => DB::raw('-position-1')]);
            $id = $phase ?? DB::table('project_phases')->insertGetId($scope + $dates + ['position' => 0]);
            array_splice($ids, $position - 1, 0, [$id]);
            foreach ($ids as $index => $key) {
                (clone $phases)->where('id', $key)->update(['position' => $index + 1] + ($key === $id ? $dates : []));
            }
            $gate = DB::table('phase_gates')->insertGetId($scope + $dates + Arr::only($data, ['shared', 'approval', 'change_id']) + [
                'author_id' => $actor->id, 'phase_id' => $id, 'revision' => $latest + 1, 'position' => $position, 'items' => json_encode($data['items'], JSON_THROW_ON_ERROR), 'checks' => json_encode($data['checks'], JSON_THROW_ON_ERROR)]);
            app(AuditTrail::class)->record($org, $actor, 'delivery.gate.revised', 'phase_gate', $gate);
        });
    }
}
