<?php

namespace Modules\Access\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

final class GovernanceReviewCalendar
{
    /** @return array<string,mixed> */
    public function forEntity(int $org, int $entity, string $today, int $page, ?int $itemId, int $historyPage, string $search = ''): array
    {
        $term = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($search)));
        $items = DB::table('governance_review_items')->where('organization_id', $org)->where('legal_entity_id', $entity)
            ->when($term !== '', fn ($q) => $q->whereRaw("LOWER(title) LIKE ? ESCAPE '!'", ['%'.$term.'%']))->orderByDesc('id')->paginate(20, ['*'], 'page', $page);
        $ids = $items->getCollection()->pluck('id')->all();
        $base = DB::table('governance_review_revisions')->where('organization_id', $org)->where('legal_entity_id', $entity)->whereIn('item_id', $ids);
        $withdrawals = DB::table('governance_review_withdrawals')->where('organization_id', $org)->where('legal_entity_id', $entity)->whereIn('item_id', $ids);
        $live = (clone $base)->whereNotIn('id', (clone $withdrawals)->select('revision_id'));
        $current = $this->latest(clone $live, $org, $entity, $today);
        $scheduled = $this->latest($live, $org, $entity, null);
        $latest = $this->latest($base, $org, $entity, null);
        $withdrawnIds = $withdrawals->pluck('revision_id')->flip();
        $complete = DB::table('governance_review_completions as c')->where('c.organization_id', $org)->where('c.legal_entity_id', $entity)->whereIn('c.item_id', $ids)
            ->join('governance_review_revisions as r', fn ($join) => $join->on('r.id', '=', 'c.revision_id')->on('r.organization_id', '=', 'c.organization_id')->on('r.legal_entity_id', '=', 'c.legal_entity_id')->on('r.item_id', '=', 'c.item_id'))
            ->get(['c.item_id', 'c.completed_at', 'r.id', 'r.version', 'r.effective_on', 'r.due_on', 'r.source_reference'])->keyBy('item_id');

        $rows = [];
        foreach ($items->items() as $item) {
            if (! $item instanceof stdClass) {
                continue;
            }
            $done = $complete->get($item->id);
            $active = $current->get($item->id);
            $last = $latest->get($item->id);
            $pending = $scheduled->get($item->id);
            $pending = $pending !== null && $pending->effective_on > $today && $done === null ? $pending : null;
            $shown = $done ?? $active ?? $pending ?? $last;
            $status = $done !== null ? 'completed' : ($active === null ? ($pending === null ? 'withdrawn' : 'scheduled') : ($shown->due_on < $today ? 'late' : ($shown->due_on === $today ? 'due_today' : 'upcoming')));

            $rows[] = [
                'id' => (int) $item->id, 'title' => (string) $item->title, 'status' => $status,
                'revisionId' => $shown === null ? null : (int) $shown->id,
                'pendingRevisionId' => $pending === null ? null : (int) $pending->id,
                'baseWithdrawn' => $last !== null && $withdrawnIds->has($last->id),
                'baseRevisionId' => $last === null ? null : (int) $last->id,
                'effectiveOn' => $shown === null ? null : (string) $shown->effective_on,
                'dueOn' => $shown === null ? null : (string) $shown->due_on,
                'sourceReference' => $shown?->source_reference,
                'completedAt' => $done?->completed_at,
                'hasScheduled' => $pending !== null,
                'canComplete' => $done === null && $active !== null,
            ];
        }
        $history = [];
        $historyTotal = 0;
        if ($itemId !== null) {
            abort_unless(DB::table('governance_review_items')->where('organization_id', $org)->where('legal_entity_id', $entity)->where('id', $itemId)->exists(), 404);
            $historyQuery = DB::table('governance_review_revisions')->where('organization_id', $org)->where('legal_entity_id', $entity)->where('item_id', $itemId);
            $historyTotal = (clone $historyQuery)->count();
            $completion = DB::table('governance_review_completions')->where('organization_id', $org)->where('legal_entity_id', $entity)->where('item_id', $itemId)->first();
            $pageRows = $historyQuery->orderByDesc('version')->forPage($historyPage, 50)->get();
            $withdrawnAt = DB::table('governance_review_withdrawals')->where('organization_id', $org)->where('legal_entity_id', $entity)
                ->where('item_id', $itemId)->whereIn('revision_id', $pageRows->pluck('id'))->pluck('withdrawn_at', 'revision_id');
            $history = $pageRows->map(static fn (object $row): array => [
                'id' => (int) $row->id, 'version' => (int) $row->version, 'effectiveOn' => (string) $row->effective_on, 'dueOn' => (string) $row->due_on,
                'sourceReference' => $row->source_reference, 'recordedAt' => (string) $row->recorded_at,
                'withdrawn' => $withdrawnAt->has($row->id), 'withdrawnAt' => $withdrawnAt->get($row->id),
                'notApplied' => ! $withdrawnAt->has($row->id) && $completion !== null && (int) $row->id !== (int) $completion->revision_id && $row->effective_on > substr((string) $completion->completed_at, 0, 10),
                'completed' => $completion !== null && (int) $row->id === (int) $completion->revision_id,
            ])->all();
        }

        return ['items' => ['data' => $rows, 'current_page' => $items->currentPage(), 'last_page' => $items->lastPage(), 'total' => $items->total()], 'history' => $history, 'historyTotal' => $historyTotal, 'historyPage' => $historyPage, 'selectedItem' => $itemId, 'today' => $today];
    }

    /** @return Collection<int|string,stdClass> */
    private function latest(Builder $base, int $org, int $entity, ?string $today): Collection
    {
        $base->when($today !== null, fn ($query) => $query->where('effective_on', '<=', $today))
            ->selectRaw('item_id, MAX(version) AS version')->groupBy('item_id');

        return DB::table('governance_review_revisions as r')->where('r.organization_id', $org)->where('r.legal_entity_id', $entity)
            ->joinSub($base, 'v', fn ($join) => $join->on('r.item_id', '=', 'v.item_id')->on('r.version', '=', 'v.version'))
            ->get(['r.*'])->keyBy('item_id');
    }
}
