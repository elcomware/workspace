<?php

namespace Modules\Delivery\Actions;

use Illuminate\Support\Facades\DB;

/**
 * Gives a project the five sprint-board lanes (Backlog, To do, In progress,
 * Review, Done) in that order. Existing columns whose name matches a lane are
 * kept with their tasks; other columns follow after the standard lanes.
 */
final class EnsureStandardLanes
{
    /** @var list<string> */
    public const array LANES = ['Backlog', 'To do', 'In progress', 'Review', 'Done'];

    public function handle(int $organizationId, int $projectId): void
    {
        DB::transaction(function () use ($organizationId, $projectId): void {
            $columns = DB::table('board_columns')
                ->where('organization_id', $organizationId)
                ->where('project_id', $projectId)
                ->orderBy('position')
                ->get(['id', 'name', 'position']);

            $byLane = [];
            $others = [];
            foreach ($columns as $column) {
                $lane = self::laneFor((string) $column->name);
                if ($lane !== null && ! isset($byLane[$lane])) {
                    $byLane[$lane] = (int) $column->id;
                } else {
                    $others[] = (int) $column->id;
                }
            }

            $ordered = [];
            foreach (self::LANES as $lane) {
                if (! isset($byLane[$lane])) {
                    $byLane[$lane] = (int) DB::table('board_columns')->insertGetId([
                        'organization_id' => $organizationId,
                        'project_id' => $projectId,
                        'name' => $lane,
                        'position' => 100000 + count($ordered) + count($columns),
                        'wip_limit' => null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $ordered[] = $byLane[$lane];
            }
            $ordered = [...$ordered, ...$others];

            // Two passes keep the (project, position) unique index satisfied.
            foreach ($ordered as $index => $id) {
                DB::table('board_columns')->where('id', $id)->update(['position' => 200000 + $index]);
            }
            foreach ($ordered as $index => $id) {
                DB::table('board_columns')->where('id', $id)->update(['position' => $index + 1]);
            }
        });
    }

    public static function laneFor(string $name): ?string
    {
        $name = strtolower(trim($name));

        return match (true) {
            $name === 'backlog' => 'Backlog',
            in_array($name, ['to do', 'todo', 'ready'], true) => 'To do',
            in_array($name, ['in progress', 'doing'], true) => 'In progress',
            in_array($name, ['review', 'in review', 'qa'], true) => 'Review',
            in_array($name, ['done', 'complete', 'completed'], true) => 'Done',
            default => null,
        };
    }
}
