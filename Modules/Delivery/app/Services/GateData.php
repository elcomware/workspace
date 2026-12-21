<?php

namespace Modules\Delivery\Services;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Services\Contracts\DeliveryMediaSpaces;

final class GateData
{
    /** @return array<string,mixed> */
    public function forProject(Project $project): array
    {
        $history = $this->history($project->id, true);
        $phases = [];
        foreach ($project->phases as $phase) {
            $phases[] = ['id' => $phase->id, 'name' => $phase->name, 'starts' => $phase->starts->toDateString(), 'ends' => $phase->ends?->toDateString(), 'history' => $history[$phase->id] ?? []];
        }

        return ['phases' => $phases, 'space' => DeliveryMediaSpaces::definitionFor($project)->key, 'checks' => DB::table('delivery_records')->where('project_id', $project->id)->orderBy('kind')->get(['id', 'title', 'kind', 'status']), 'changes' => DB::table('change_requests')->where('project_id', $project->id)->where('decision', 'Approved')->get(['id', 'details'])];
    }

    /** Explicit allowlist for every public version. A private current version closes the entire gate.
     * @return array<string,mixed> */
    public function shared(int $project): array
    {
        $groups = $this->history($project, false);
        $phases = [];
        foreach ($groups as $versions) {
            if (! $versions[0]->shared) {
                continue;
            }
            $history = [];
            foreach ($versions as $version) {
                if (! $version->shared) {
                    continue;
                }
                $items = [];
                foreach ($version->items as $item) {
                    if ($item['shared']) {
                        $items[] = Arr::only($item, ['title', 'description', 'criteria', 'format', 'due', 'status']);
                    }
                }
                $history[] = Arr::only((array) $version, ['id', 'name', 'revision', 'starts', 'ends', 'decision', 'conditions', 'approval', 'response', 'comment', 'responded_at']) + ['items' => $items];
            }
            $phases[] = $history;
        }

        return ['phases' => $phases, 'milestones' => DB::table('project_milestones')->where('project_id', $project)->where('shared', true)->orderBy('due_on')->get(['id', 'name', 'due_on', 'done_at']), 'records' => DB::table('delivery_records')->where('project_id', $project)->where('shared', true)->where('kind', '!=', 'Process')->orderByDesc('id')->get(['id', 'revision', 'kind', 'title', 'status', 'summary'])];
    }

    /** Keep older gate revisions bound to their own file history.
     * @return array<int,list<\stdClass>>
     */
    private function history(int $project, bool $staff): array
    {
        $files = DB::table('phase_gate_files as f')->join('phase_gates as g', 'g.id', '=', 'f.gate_id')
            ->leftJoin('deliverable_versions as v', 'v.id', '=', 'f.version_id')
            ->where('g.project_id', $project)->orderBy('f.id')
            ->get(['f.gate_id', 'f.item_key', 'f.title', 'v.published_at', 'v.review_status'])->groupBy('gate_id');
        $query = DB::table('phase_gates as g')->join('project_phases as p', 'p.id', '=', 'g.phase_id')->where('g.project_id', $project)->orderBy('p.position')->orderBy('g.revision')->select('g.*');
        if ($staff) {
            $query->leftJoin('users as client', 'client.id', '=', 'g.client_id')->addSelect('client.name as client_name');
        }
        $groups = [];
        $statuses = $attachments = [];
        foreach ($query->get() as $gate) {
            foreach ($files->get($gate->id, []) as $file) {
                if ($file->published_at !== null) {
                    $statuses[$file->item_key] = match ($file->review_status) {
                        'approved' => 'Accepted','changes_requested' => 'Rejected',default => 'Delivered'
                    };
                } elseif ($staff) {
                    $attachments[$file->item_key] = $file->title;
                }
            }
            $gate->checks = json_decode($gate->checks, true, 512, JSON_THROW_ON_ERROR);
            $items = GateItems::read($gate->items, $gate->id);
            foreach ($items as &$item) {
                $item['status'] = $statuses[$item['key']] ?? $item['status'];
                if ($staff) {
                    $item['attachment'] = $attachments[$item['key']] ?? null;
                }
            }
            unset($item);
            $gate->items = $items;
            if ($staff) {
                $gate->changes = $this->diff($gate, $groups[$gate->phase_id][$gate->revision - 2] ?? null);
            }
            $groups[$gate->phase_id][] = $gate;
        }

        return array_map(fn ($versions) => array_reverse($versions), $groups);
    }

    /** @return list<string> */
    private function diff(\stdClass $gate, ?\stdClass $before): array
    {
        if (! $before) {
            return ['Initial scope'];
        }
        $changes = [];
        foreach (['name' => 'Phase name', 'position' => 'Phase order', 'starts' => 'Start date', 'ends' => 'Finish date', 'shared' => 'Visibility', 'approval' => 'Client agreement requirement', 'checks' => 'Checklist'] as $field => $label) {
            if ($gate->$field !== $before->$field) {
                $changes[] = $label.' changed';
            }
        }
        $old = array_column($before->items, null, 'key');
        foreach ($gate->items as $item) {
            $key = $item['key'];
            if (! isset($old[$key])) {
                $changes[] = 'Added '.$item['title'];
            } elseif (Arr::except($old[$key], ['attachment']) != Arr::except($item, ['attachment'])) {
                $changes[] = 'Updated '.$item['title'];
            }
            unset($old[$key]);
        }
        foreach ($old as $item) {
            $changes[] = 'Removed '.$item['title'];
        }

        return $changes ?: ['Scope re-baselined'];
    }
}
