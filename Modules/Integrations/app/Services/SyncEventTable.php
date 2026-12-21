<?php

namespace Modules\Integrations\Services;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Integrations\Models\SyncEvent;

/**
 * Server-mode DataTable query for the Integrations module's sync event log.
 */
final class SyncEventTable
{
    /** @return array{rows: list<array<string, mixed>>, serverState: array<string, mixed>} */
    public function forOrganization(Organization $organization, Request $request): array
    {
        $active = $request->string('view', 'integrations')->toString() === 'log';
        $page = $active ? max(1, $request->integer('page', 1)) : 1;
        $perPage = $active ? max(5, min(100, $request->integer('per_page', 20))) : 20;
        $search = $active ? trim($request->string('search')->toString()) : '';
        $sortKey = $active ? $request->string('sort', 'created_at')->toString() : 'created_at';
        $sortDir = $active && $request->string('dir')->toString() === 'asc' ? 'asc' : 'desc';
        $rawFilters = $active ? $request->input('filters', []) : [];
        $filters = is_array($rawFilters) ? $this->normalizeFilters($rawFilters) : [];

        $baseQuery = SyncEvent::query()
            ->where('sync_events.organization_id', $organization->id)
            ->leftJoin('integrations', 'integrations.id', '=', 'sync_events.integration_id');

        $providerFacets = (clone $baseQuery)
            ->toBase()
            ->selectRaw("coalesce(integrations.provider, 'unknown') as value, count(*) as aggregate")
            ->groupByRaw("coalesce(integrations.provider, 'unknown')")
            ->orderByRaw("coalesce(integrations.provider, 'unknown')")
            ->get()
            ->map(static fn (object $r): array => ['value' => (string) $r->value, 'count' => (int) $r->aggregate])
            ->values()
            ->all();

        $statusFacets = (clone $baseQuery)
            ->toBase()
            ->selectRaw('sync_events.status as value, count(*) as aggregate')
            ->groupBy('sync_events.status')
            ->orderBy('sync_events.status')
            ->get()
            ->map(static fn (object $r): array => ['value' => (string) $r->value, 'count' => (int) $r->aggregate])
            ->values()
            ->all();

        $directionFacets = (clone $baseQuery)
            ->toBase()
            ->selectRaw('sync_events.direction as value, count(*) as aggregate')
            ->groupBy('sync_events.direction')
            ->orderBy('sync_events.direction')
            ->get()
            ->map(static fn (object $r): array => ['value' => (string) $r->value, 'count' => (int) $r->aggregate])
            ->values()
            ->all();

        $query = (clone $baseQuery)->select([
            'sync_events.id',
            'sync_events.external_key',
            'sync_events.direction',
            'sync_events.topic',
            'sync_events.attempts',
            'sync_events.status',
            'sync_events.error_code',
            'sync_events.created_at',
            'integrations.name as integration_name',
            'integrations.provider as provider',
        ]);

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(static function (Builder $q) use ($like): void {
                $q->where('sync_events.topic', 'like', $like)
                    ->orWhere('sync_events.external_key', 'like', $like)
                    ->orWhere('integrations.provider', 'like', $like)
                    ->orWhere('integrations.name', 'like', $like)
                    ->orWhere('sync_events.error_code', 'like', $like);
            });
        }

        if (! empty($filters['provider'])) {
            $query->whereIn('integrations.provider', $filters['provider']);
        }
        if (! empty($filters['status'])) {
            $query->whereIn('sync_events.status', $filters['status']);
        }
        if (! empty($filters['direction'])) {
            $query->whereIn('sync_events.direction', $filters['direction']);
        }

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);

        match ($sortKey) {
            'provider' => $query->orderBy('integrations.provider', $sortDir)->orderByDesc('sync_events.id'),
            'topic' => $query->orderBy('sync_events.topic', $sortDir)->orderByDesc('sync_events.id'),
            'status' => $query->orderBy('sync_events.status', $sortDir)->orderByDesc('sync_events.id'),
            'direction' => $query->orderBy('sync_events.direction', $sortDir)->orderByDesc('sync_events.id'),
            'attempts' => $query->orderBy('sync_events.attempts', $sortDir)->orderByDesc('sync_events.id'),
            default => $query->orderBy('sync_events.created_at', $sortDir)->orderByDesc('sync_events.id'),
        };

        $items = $query->forPage($page, $perPage)->get();
        $rows = [];
        foreach ($items as $e) {
            /** @var SyncEvent $e */
            $rows[] = [
                'id' => $e->id,
                'provider' => (string) ($e->getAttribute('provider') ?? '—'),
                'integration_name' => (string) ($e->getAttribute('integration_name') ?? '—'),
                'topic' => $e->topic,
                'external_key' => $e->external_key,
                'direction' => $e->direction,
                'attempts' => $e->attempts,
                'status' => $e->status,
                'error_code' => $e->error_code ?? '—',
                'created_at' => $e->created_at?->toIso8601String() ?? '',
            ];
        }

        return [
            'rows' => $rows,
            'serverState' => [
                'total' => $total,
                'page' => $page,
                'perPage' => $perPage,
                'sort' => ['key' => $sortKey, 'dir' => $sortDir],
                'filters' => $filters,
                'facets' => [
                    'provider' => $providerFacets,
                    'status' => $statusFacets,
                    'direction' => $directionFacets,
                ],
            ],
        ];
    }

    /**
     * @param  array<mixed, mixed>  $raw
     * @return array<string, list<string>>
     */
    private function normalizeFilters(array $raw): array
    {
        $out = [];
        foreach ($raw as $key => $values) {
            if (! is_string($key)) {
                continue;
            }
            $list = is_array($values) ? $values : [$values];
            $clean = array_values(array_filter(array_map(
                static fn ($v): string => is_scalar($v) ? trim((string) $v) : '',
                $list,
            ), static fn (string $v): bool => $v !== ''));
            if ($clean !== []) {
                $out[$key] = $clean;
            }
        }

        return $out;
    }
}
