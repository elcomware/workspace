<?php

namespace Modules\Delivery\Services;

use Illuminate\Support\Facades\DB;

final class LegacyControls
{
    public const ACTOR = 'Legacy control import';

    /**
     * Import references belong to the immutable first revision, never to editable form fields.
     *
     * @return array<string,string> Source row to current register status
     */
    public static function imports(int $project): array
    {
        $rows = DB::table('delivery_record_history as h')
            ->join('delivery_records as r', 'r.id', '=', 'h.record_id')
            ->where('r.project_id', $project)->where('h.revision', 1)
            ->where('h.actor', self::ACTOR)->get(['h.snapshot', 'r.status']);
        $statuses = [];
        foreach ($rows as $row) {
            $statuses[json_decode($row->snapshot, true, flags: JSON_THROW_ON_ERROR)['legacy']] = $row->status;
        }

        return $statuses;
    }

    public static function blocksHandover(int $organization, int $project): bool
    {
        $scope = ['organization_id' => $organization, 'project_id' => $project];
        $statuses = self::imports($project);
        // The current register already checks risks by their current probability and impact.
        foreach (DB::table('project_risks')->where($scope)->where('status', 'open')
            ->where(fn ($q) => $q->where('is_issue', true)->orWhereRaw('likelihood * impact >= 15'))->pluck('id') as $id) {
            if (! isset($statuses['risk:'.$id])) {
                return true;
            }
        }
        // Some legacy cells have no single corresponding process and are preserved as reports.
        foreach (DB::table('project_control_cells')->where($scope)->whereIn('state', ['Planned', 'In progress'])->pluck('id') as $id) {
            if (in_array($statuses['cell:'.$id] ?? 'Open', ['Open', 'In progress', 'Not started'], true)) {
                return true;
            }
        }

        return false;
    }
}
