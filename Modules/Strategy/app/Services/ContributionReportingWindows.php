<?php

namespace Modules\Strategy\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Exact evidence periods are pinned while the contribution root is locked. */
final class ContributionReportingWindows
{
    public function pinned(int $organizationId, int $contributionId, string $start, string $end): ?int
    {
        $rows = DB::table('indicator_source_allocations as a')
            ->join('indicator_source_periods as p', fn ($j) => $j->on('a.organization_id', 'p.organization_id')->on('a.source_period_id', 'p.id'))
            ->where('a.organization_id', $organizationId)->where('a.contribution_id', $contributionId)
            ->whereDate('p.period_start', '<=', $end)->whereDate('p.period_end', '>=', $start)
            ->get(['a.definition_id', 'p.period_start', 'p.period_end']);
        $definition = null;
        foreach ($rows as $row) {
            if (substr((string) $row->period_start, 0, 10) !== $start || substr((string) $row->period_end, 0, 10) !== $end
                || ($definition !== null && $definition !== (int) $row->definition_id)) {
                $this->invalid('Use the configured reporting window without overlap.');
            }
            $definition = (int) $row->definition_id;
        }

        return $definition;
    }

    /**
     * Validate a disjoint, ordered locked allocation set in three set queries.
     *
     * @param  array<int,int>  $definitions  contribution id => definition id
     */
    public function assertUsableMany(int $organizationId, array $definitions, string $start, string $end): void
    {
        $ids = array_keys($definitions);
        $prior = [];
        $existing = DB::table('contribution_checkins')->where('organization_id', $organizationId)->whereIntegerInRaw('contribution_id', $ids)
            ->whereDate('period_start', '<=', $end)->whereDate('period_end', '>=', $start)
            ->distinct()->get(['contribution_id', 'definition_id', 'period_start', 'period_end']);
        foreach ($existing as $row) {
            $id = (int) $row->contribution_id;
            if (substr((string) $row->period_start, 0, 10) !== $start || substr((string) $row->period_end, 0, 10) !== $end
                || (isset($prior[$id]) && $prior[$id] !== (int) $row->definition_id)) {
                $this->invalid('This check-in overlaps an existing reporting period.');
            }
            $prior[$id] = (int) $row->definition_id;
        }

        $pinned = [];
        $pins = DB::table('indicator_source_allocations as a')
            ->join('indicator_source_periods as p', fn ($j) => $j->on('a.organization_id', 'p.organization_id')->on('a.source_period_id', 'p.id'))
            ->where('a.organization_id', $organizationId)->whereIntegerInRaw('a.contribution_id', $ids)
            ->whereDate('p.period_start', '<=', $end)->whereDate('p.period_end', '>=', $start)
            ->get(['a.contribution_id', 'a.definition_id', 'p.period_start', 'p.period_end']);
        foreach ($pins as $row) {
            $id = (int) $row->contribution_id;
            if (substr((string) $row->period_start, 0, 10) !== $start || substr((string) $row->period_end, 0, 10) !== $end
                || (isset($pinned[$id]) && $pinned[$id] !== (int) $row->definition_id)) {
                $this->invalid('Use the configured reporting window without overlap.');
            }
            $pinned[$id] = (int) $row->definition_id;
        }

        $latest = DB::table('contribution_definitions')->where('organization_id', $organizationId)->whereIntegerInRaw('contribution_id', $ids)
            ->where('status', 'validated')->whereDate('starts', '<=', $start)->whereDate('ends', '>=', $end)
            ->selectRaw('contribution_id, id, row_number() over (partition by contribution_id order by revision desc) as position');
        $current = DB::query()->fromSub($latest, 'applicable_versions')->where('position', 1)->pluck('id', 'contribution_id');
        foreach ($definitions as $id => $definitionId) {
            $expected = $prior[$id] ?? $pinned[$id] ?? $current->get($id);
            if ((int) $expected !== $definitionId || (isset($pinned[$id]) && $pinned[$id] !== $definitionId)) {
                $this->invalid('Use the validated contribution definition for this period.');
            }
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['source' => __($message)]);
    }
}
