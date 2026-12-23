<?php

namespace Modules\Strategy\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Strategy\Models\ContributionCheckin;
use Modules\Strategy\Models\StrategicContribution;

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

    public function assertUsable(StrategicContribution $record, int $definitionId, string $start, string $end): void
    {
        $query = ContributionCheckin::query()->where('organization_id', $record->organization_id)->where('contribution_id', $record->id);
        if ((clone $query)->whereDate('period_start', '<=', $end)->whereDate('period_end', '>=', $start)
            ->where(fn ($q) => $q->whereDate('period_start', '<>', $start)->orWhereDate('period_end', '<>', $end))->exists()) {
            $this->invalid('This check-in overlaps an existing reporting period.');
        }
        $previous = $query->whereDate('period_start', $start)->whereDate('period_end', $end)->orderByDesc('revision')->first();
        $pinned = $this->pinned($record->organization_id, $record->id, $start, $end);
        $expected = $previous->definition_id ?? $pinned ?? $record->definitions()
            ->where('organization_id', $record->organization_id)->where('status', 'validated')
            ->whereDate('starts', '<=', $start)->whereDate('ends', '>=', $end)->orderByDesc('revision')->value('id');
        if ((int) $expected !== $definitionId || ($pinned !== null && $pinned !== $definitionId)) {
            $this->invalid('Use the validated contribution definition for this period.');
        }
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['source' => __($message)]);
    }
}
