<?php

namespace Modules\Delivery\Actions;

use App\Contracts\Media\MediaSelections;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Services\Contracts\DeliveryMediaSpaces;
use Modules\Delivery\Services\RegisterData;

final class WriteRegister
{
    /** @param array<string,mixed> $input */
    public function handle(Organization $org, Project $project, Membership $actor, array $input): void
    {
        DB::transaction(function () use ($org, $project, $actor, $input) {
            $p = Project::where('organization_id', $org->id)->lockForUpdate()->findOrFail($project->id);
            if ($p->stage === 'Complete') {
                throw ValidationException::withMessages(['project' => 'Project is complete.']);
            }
            $scope = DB::table('delivery_records')->where('project_id', $p->id);
            $author = 'Member '.$actor->id;
            if (isset($input['template'])) {
                validator($input, ['template' => 'required|string|max:100'])->validate();
                $settings = [];
                foreach ($scope->where('kind', 'Process')->get() as $r) {
                    $settings[$r->process] = array_intersect_key(json_decode($r->data, true), array_flip(['reason', 'owner']));
                }
                DB::table('delivery_templates')->insert(['organization_id' => $org->id, 'name' => $input['template'], 'settings' => json_encode($settings)]);

                return;
            }
            if (isset($input['apply'])) {
                validator($input, ['apply' => 'required|integer'])->validate();
                $template = DB::table('delivery_templates')->where('organization_id', $org->id)->where('id', $input['apply'])->firstOrFail();
                $existing = $scope->where('kind', 'Process')->pluck('process')->all();
                foreach (json_decode($template->settings, true) as $key => $data) {
                    if (! in_array($key, $existing, true)) {
                        $this->handle($org, $p, $actor, ['kind' => 'Process', 'process' => $key, 'data' => $data, 'status' => empty($data['reason']) ? 'Not started' : 'Not applicable']);
                    }
                }

                return;
            }
            if (isset($input['ids'])) {
                validator($input, ['ids' => 'required|array|max:100', 'ids.*' => 'integer|distinct'])->validate();
                $rows = $scope->whereIn('id', $input['ids'])->whereNotIn('kind', ['Process', 'Change'])->get();
                abort_unless(count($input['ids']) === $rows->count(), 404);
                foreach ($rows as $row) {
                    $this->save(['status' => 'Done'], $author, $row);
                }

                return;
            }
            $catalog = RegisterData::processes();
            $link = fn (string $table) => ['nullable', 'integer', Rule::exists($table, 'id')->where('project_id', $p->id)];
            validator($input, [
                'id' => 'nullable|integer', 'revision' => 'required_with:id|integer', 'kind' => 'required|in:Process,Risk,Issue,Assumption,Constraint,Decision,Change,Stakeholder,Lesson,Quality,RACI,Communication,Procurement,Report',
                'title' => 'required_unless:kind,Process|string|max:230', 'summary' => 'nullable|string|max:5000', 'shared' => 'boolean',
                'status' => 'required|in:Open,Not started,In progress,Done,Verified,Not applicable,Mitigated,Closed',
                'process' => ['required_if:kind,Process', 'nullable', Rule::in(array_keys($catalog))],
                'data' => 'array|max:40', 'data.*' => 'nullable|string|max:3000',
                'data.owner' => ['nullable', 'integer', Rule::exists('memberships', 'id')->where('organization_id', $org->id)->where('status', 'active')],
                'data.phase' => $link('project_phases'), 'data.deliverable' => $link('deliverables'), 'data.task' => $link('tasks'),
                'data.probability' => 'required_if:kind,Risk|integer|between:1,5', 'data.impact' => 'required_if:kind,Risk|integer|between:1,5',
                'data.strategy' => 'nullable|in:Avoid,Transfer,Mitigate,Accept,Escalate,Exploit,Share,Enhance',
                'data.review' => 'nullable|date_format:Y-m-d', 'data.reason' => 'required_if:status,Not applicable|nullable|string',
                'data.residual' => 'nullable|integer|between:1,25', 'data.power' => 'nullable|integer|between:1,5', 'data.interest' => 'nullable|integer|between:1,5',
                'data.days' => 'nullable|integer|between:-3650,3650', 'data.cost' => 'nullable|numeric|between:-1000000000000,1000000000000', 'data.file' => 'nullable|integer',
            ])->validate();
            $kind = $input['kind'];
            $matrix = $kind === 'Process';
            $old = isset($input['id']) ? (clone $scope)->where('kind', $kind)->where('id', $input['id'])->lockForUpdate()->firstOrFail() : null;
            $key = $input['process'] ?? null;
            if (($old && $old->revision !== (int) $input['revision']) || ($matrix && ($old ? $key !== $old->process : $scope->where('kind', 'Process')->where('process', $key)->exists()))) {
                throw ValidationException::withMessages(['revision' => 'Reload this record to see the latest changes.']);
            }
            $data = $input['data'] ?? [];
            unset($data['clientComment'],$data['fileTitle']);
            $shared = ! $matrix && ($input['shared'] ?? false);
            $values = ['project_id' => $p->id, 'process' => $key, 'kind' => $kind, 'title' => $matrix ? $catalog[$key][4] : $input['title'], 'summary' => $input['summary'] ?? null, 'status' => $input['status'], 'shared' => $shared];
            if ($kind === 'Change') {
                if ($old) {
                    throw ValidationException::withMessages(['change' => 'Submit a new request to amend an existing change.']);
                }
                $change = app(RaiseChangeRequest::class)->handle($org, $actor, $p, ['details' => $input['title'], 'cost_delta' => $data['cost'] ?? 0, 'days_delta' => (int) ($data['days'] ?? 0)]);
                $values['change_id'] = $change->id;
                $values['status'] = $shared ? 'Awaiting client' : 'Awaiting sponsor';
            }
            $versions = [];
            if (! empty($data['file'])) {
                $file = app(MediaSelections::class)->resolve($actor, DeliveryMediaSpaces::definitionFor($p)->key, (int) $data['file'], false);
                $data['fileTitle'] = $file['title'];
                $versions['file'] = $file['version_id'];
            }
            if ($values['status'] !== 'Not applicable') {
                unset($data['reason']);
            }
            $values['data'] = json_encode($data, JSON_FORCE_OBJECT | JSON_THROW_ON_ERROR);
            $id = $this->save($values, $author, $old);
            if ($versions || $old) {
                app(MediaSelections::class)->sync($actor, 'delivery_record', $id, 'evidence', $versions);
            }
        });
    }

    public function clientDecision(int $projectId, int $id, int $revision, bool $approve, string $comment, int $clientId): void
    {
        DB::transaction(function () use ($projectId, $id, $revision, $approve, $comment, $clientId) {
            $old = DB::table('delivery_records')->where(['project_id' => $projectId, 'id' => $id, 'revision' => $revision, 'kind' => 'Change', 'shared' => true, 'status' => 'Awaiting client'])->lockForUpdate()->firstOrFail();
            $data = json_decode($old->data, true);
            $data['clientComment'] = $comment;
            $this->save(['data' => json_encode($data), 'status' => $approve ? 'Client approved' : 'Changes requested'], 'Client '.$clientId, $old);
        });
    }

    public function sponsorDecision(int $projectId, int $changeId, int $actor, bool $approve): void
    {
        $old = DB::table('delivery_records')->where(['project_id' => $projectId, 'change_id' => $changeId])->lockForUpdate()->first();
        if (! $old) {
            return;
        }
        if ($approve && $old->shared && $old->status !== 'Client approved') {
            throw ValidationException::withMessages(['change' => 'Client approval is required first.']);
        }
        $this->save(['status' => $approve ? 'Approved' : 'Declined'], 'Member '.$actor, $old);
    }

    /** @param array<string,mixed> $values */
    private function save(array $values, string $author, ?\stdClass $old): int
    {
        $values['revision'] = ($old->revision ?? 0) + 1;
        $values['updated_at'] = now();
        if ($old) {
            $id = $old->id;
            DB::table('delivery_records')->where('id', $id)->update($values);
        } else {
            $id = DB::table('delivery_records')->insertGetId($values + ['created_at' => now()]);
        }
        $snapshot = $values + (array) $old;
        $snapshot['data'] = json_decode($snapshot['data']);
        DB::table('delivery_record_history')->insert(['record_id' => $id, 'revision' => $values['revision'], 'actor' => $author, 'at' => now(), 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);

        return $id;
    }
}
