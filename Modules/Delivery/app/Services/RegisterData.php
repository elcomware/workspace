<?php

namespace Modules\Delivery\Services;

use Illuminate\Support\Facades\DB;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Services\Contracts\DeliveryMediaSpaces;

final class RegisterData
{
    /** @return array<string,array<int,string>> */
    public static function processes(): array
    {
        $result = [];
        foreach (file(__DIR__.'/processes.txt', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            $fields = explode('|', $line);
            $result[$fields[0]] = $fields;
        }

        return $result;
    }

    /** @return array<string,mixed> */
    public function forProject(Project $project): array
    {
        $query = DB::table('delivery_records')->where('project_id', $project->id);
        $page = [];
        if (request()->query('tab') === 'registers') {
            $page = app(RegisterPage::class)->forProject($project);
            $query->whereIn('id', $page['ids']);
        }
        $records = $query->orderByDesc('updated_at')->orderByDesc('id')->get();
        if ($page) {
            $byId = $records->keyBy('id');
            $records = collect($page['ids'])->map(fn ($id) => $byId->get($id))->filter()->values();
        }
        $history = DB::table('delivery_record_history')->whereIn('record_id', $records->pluck('id'))->orderByDesc('revision')->get()->groupBy('record_id');
        foreach ($records as $r) {
            $r->data = json_decode($r->data);
            $r->history = $history->get($r->id, []);
        }

        $awaiting = DB::table('delivery_records')->where('project_id', $project->id)->where('shared', true)->where('status', 'Awaiting client')->count();

        return $page + ['awaiting' => $awaiting, 'records' => $records, 'catalog' => array_values(self::processes()), 'space' => DeliveryMediaSpaces::definitionFor($project)->key, 'templates' => DB::table('delivery_templates')->where('organization_id', $project->organization_id)->get(['id', 'name']), 'phases' => $project->phases()->get(['id', 'name']), 'deliverables' => $project->deliverables()->get(['id', 'title'])];
    }
}
