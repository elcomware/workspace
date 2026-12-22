<?php

namespace Modules\Finance\Services;

use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\FiscalPeriod;

/** Fiscal periods of an entity with what was posted in each, and the history of closing and reopening. */
final class PeriodsData
{
    public function __construct(private readonly FiscalCalendar $calendar) {}

    /** @return array{periods: list<array<string, mixed>>, history: array<int, array<string, mixed>>} */
    public function forEntity(int $organizationId, int $entityId, int $existingMonth): array
    {
        $periods = FiscalPeriod::query()->ofEntity($organizationId, $entityId)->orderByDesc('starts')->get();
        $posted = DB::table('journal_entries as e')
            ->join('journal_lines as l', fn ($j) => $j->on('l.entry_id', '=', 'e.id')->on('l.organization_id', '=', 'e.organization_id'))
            ->where('e.organization_id', $organizationId)->where('e.legal_entity_id', $entityId)->where('e.status', 'posted')
            ->groupBy('e.period_id')->selectRaw('e.period_id, SUM(l.debit) as total, COUNT(DISTINCT e.id) as entries')->get()->keyBy('period_id');
        $drafts = DB::table('journal_entries')->where('organization_id', $organizationId)->where('legal_entity_id', $entityId)->where('status', 'draft')
            ->groupBy('period_id')->selectRaw('period_id, COUNT(*) as drafts')->pluck('drafts', 'period_id');

        $years = $this->calendar->periodWindows($organizationId, $entityId, $existingMonth, array_values($periods
            ->map(fn (FiscalPeriod $period): array => ['starts' => $period->starts->toDateString(), 'ends' => $period->ends->toDateString()])->all()));
        $rows = [];
        foreach ($periods as $index => $period) {
            $rows[] = [
                'id' => $period->id,
                'starts' => $period->starts->toDateString(),
                'ends' => $period->ends->toDateString(),
                'status' => $period->status,
                'accountingYear' => $years[$index],
                'closedBy' => $period->closed_by,
                'closedAt' => $period->closed_at?->toIso8601String(),
                'entries' => (int) ($posted->get($period->id)->entries ?? 0),
                'posted' => Money::of($posted->get($period->id)->total ?? 0),
                'drafts' => (int) ($drafts[$period->id] ?? 0),
            ];
        }

        $history = DB::table('fiscal_period_events as v')
            ->join('fiscal_periods as p', fn ($j) => $j->on('p.id', '=', 'v.period_id')->on('p.organization_id', '=', 'v.organization_id'))
            ->where('v.organization_id', $organizationId)->where('v.legal_entity_id', $entityId)
            ->orderByDesc('v.created_at')->orderByDesc('v.id')->limit(40)
            ->get(['v.id', 'v.period_id', 'p.starts', 'p.ends', 'v.action', 'v.actor_id', 'v.reason', 'v.created_at'])
            ->map(static fn (object $r): array => [
                'id' => (int) $r->id, 'periodId' => (int) $r->period_id, 'starts' => substr((string) $r->starts, 0, 10), 'ends' => substr((string) $r->ends, 0, 10),
                'action' => $r->action, 'actorId' => $r->actor_id !== null ? (int) $r->actor_id : null, 'reason' => $r->reason, 'at' => (string) $r->created_at,
            ])->values()->all();

        return ['periods' => $rows, 'history' => $history];
    }
}
