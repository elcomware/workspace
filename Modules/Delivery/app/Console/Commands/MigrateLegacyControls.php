<?php

namespace Modules\Delivery\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Services\LegacyControls;
use Modules\Delivery\Services\RegisterData;
use stdClass;

final class MigrateLegacyControls extends Command
{
    protected $signature = 'delivery:migrate-legacy {--dry-run : Count records without saving}';

    protected $description = 'Copy legacy Delivery control cells, risks and issues to internal versioned records';

    private const AREAS = ['Integration', 'Scope', 'Schedule', 'Cost', 'Quality', 'Resource', 'Communications', 'Risk', 'Procurement', 'Stakeholder'];

    private const GROUPS = ['Initiating', 'Planning', 'Executing', 'Monitoring and controlling', 'Closing'];

    public function handle(): int
    {
        $catalog = RegisterData::processes();
        $count = 0;
        $projects = DB::table('project_control_cells')->select('project_id')
            ->union(DB::table('project_risks')->select('project_id'))->orderBy('project_id');

        foreach ($projects->cursor() as $project) {
            $count += DB::transaction(function () use ($project, $catalog): int {
                $id = $project->project_id;
                $org = DB::table('projects')->where('id', $id)->lockForUpdate()->value('organization_id');
                $scope = ['organization_id' => $org, 'project_id' => $id];
                $imports = LegacyControls::imports($id);
                $existing = DB::table('delivery_records')->where('project_id', $id)->where('kind', 'Process')->pluck('process')->all();
                $created = 0;
                foreach (['cell' => 'project_control_cells', 'risk' => 'project_risks'] as $type => $table) {
                    foreach (DB::table($table)->where($scope)->orderBy('id')->cursor() as $row) {
                        $source = $type.':'.$row->id;
                        if (isset($imports[$source])) {
                            continue;
                        }
                        $fields = $type === 'cell' ? $this->cell($row, $catalog, $existing) : $this->risk($row);
                        if (! $this->option('dry-run')) {
                            $this->insert($source, $row, $fields);
                        }
                        $created++;
                    }
                }

                return $created;
            });
        }

        $this->info(($this->option('dry-run') ? 'Would import ' : 'Imported ').$count.' records.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string,array<int,string>>  $catalog
     * @param  array<int,string>  $existing
     * @return array<string,mixed>
     */
    private function cell(stdClass $row, array $catalog, array $existing): array
    {
        [$area, $group] = array_map('intval', explode('-', $row->cell_key));
        $area = self::AREAS[$area];
        $group = self::GROUPS[$group];
        $matches = array_filter($catalog, fn ($p) => $p[1] === $area && $p[2] === $group);
        $process = count($matches) === 1 ? array_key_first($matches) : null;
        $data = ['owner' => (string) $row->owner_id, 'evidence' => $row->evidence];

        // A group-wide sign-off is not proof of verification for each constituent process.
        if ($process === null || in_array($process, $existing, true)) {
            $status = match ($row->state) {
                'Planned' => 'Open',
                'In progress' => 'In progress',
                default => 'Closed',
            };

            return ['kind' => 'Report', 'process' => $process, 'title' => "Legacy control · $area · $group", 'summary' => $row->state."\n".$row->evidence, 'status' => $status, 'data' => $data];
        }
        if ($row->state === 'Not applicable') {
            $data['reason'] = $row->evidence;
        }

        return ['kind' => 'Process', 'process' => $process, 'title' => $catalog[$process][4], 'status' => $row->state === 'Planned' ? 'Not started' : $row->state, 'data' => $data];
    }

    /** @return array<string,mixed> */
    private function risk(stdClass $row): array
    {
        $data = ['owner' => (string) $row->owner_id, 'review' => $row->review_on ?? '', 'probability' => (string) $row->likelihood, 'impact' => (string) $row->impact];
        if ($row->is_issue) {
            $data += ['severity' => (string) $row->impact, 'resolution' => $row->response];
        } else {
            $data['response'] = $row->response;
        }

        return ['kind' => $row->is_issue ? 'Issue' : 'Risk', 'title' => mb_substr($row->description, 0, 230), 'summary' => mb_strlen($row->description) > 230 ? $row->description : null, 'status' => ucfirst($row->status), 'data' => $data];
    }

    /** @param array<string,mixed> $fields */
    private function insert(string $source, stdClass $row, array $fields): void
    {
        $fields += ['project_id' => $row->project_id, 'revision' => 1, 'shared' => false, 'created_at' => $row->created_at, 'updated_at' => $row->updated_at];
        $snapshot = $fields + ['legacy' => $source, 'original' => $row];
        $fields['data'] = json_encode($fields['data'], JSON_THROW_ON_ERROR);
        $id = DB::table('delivery_records')->insertGetId($fields);
        DB::table('delivery_record_history')->insert(['record_id' => $id, 'revision' => 1, 'actor' => LegacyControls::ACTOR, 'at' => now(), 'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);
    }
}
