<?php

namespace Modules\Communications\Services;

use App\Contracts\Access\MemberDirectory;
use App\Contracts\Documents\DocumentRevisions;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Communications\Models\Conversation;
use Modules\Communications\Models\ConversationMessage;
use Modules\Communications\Models\MailQueueItem;

/**
 * Server-mode DataTable queries for the Inbox module's "All threads" and
 * "Mail queue" views. Filters, sorting and pagination all execute on the
 * server so large histories never flood Inertia props.
 */
final class InboxTables
{
    public function __construct(
        private readonly MemberDirectory $directory,
        private readonly DocumentRevisions $revisions,
    ) {}

    /** @return array{rows: list<array<string, mixed>>, serverState: array<string, mixed>} */
    public function threads(Organization $organization, Request $request): array
    {
        $active = $request->string('view', 'inbox')->toString() === 'threads';
        $page = $active ? max(1, $request->integer('page', 1)) : 1;
        $perPage = $active ? max(5, min(100, $request->integer('per_page', 20))) : 20;
        $search = $active ? trim($request->string('search')->toString()) : '';
        $sortKey = $active ? $request->string('sort', 'updated')->toString() : 'updated';
        $sortDir = $active && $request->string('dir')->toString() === 'asc' ? 'asc' : 'desc';
        $rawFilters = $active ? $request->input('filters', []) : [];
        $filters = is_array($rawFilters) ? $this->normalizeFilters($rawFilters) : [];

        $baseQuery = Conversation::query()
            ->where('organization_id', $organization->id);

        $channelFacets = (clone $baseQuery)
            ->toBase()
            ->selectRaw('channel, count(*) as aggregate')
            ->groupBy('channel')
            ->orderBy('channel')
            ->get()
            ->map(static fn (object $r): array => ['value' => (string) $r->channel, 'count' => (int) $r->aggregate])
            ->values()
            ->all();

        $unreadCountAll = (clone $baseQuery)
            ->whereHas('messages', static fn (Builder $q) => $q->where('direction', 'client')->whereNull('read_at'))
            ->count();
        $totalAll = (clone $baseQuery)->count();

        $query = (clone $baseQuery)
            ->withCount([
                'messages as message_count',
                'messages as unread_count' => static fn (Builder $q) => $q->where('direction', 'client')->whereNull('read_at'),
            ]);

        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(static function (Builder $q) use ($like): void {
                $q->where('title', 'like', $like)
                    ->orWhere('contact_name', 'like', $like)
                    ->orWhere('contact', 'like', $like)
                    ->orWhere('topic', 'like', $like)
                    ->orWhere('summary', 'like', $like);
            });
        }

        if (! empty($filters['channel'])) {
            $query->whereIn('channel', $filters['channel']);
        }

        if (! empty($filters['read_state'])) {
            $wantsUnread = in_array('Unread', $filters['read_state'], true);
            $wantsRead = in_array('Read', $filters['read_state'], true);
            if ($wantsUnread && ! $wantsRead) {
                $query->whereHas('messages', static fn (Builder $q) => $q->where('direction', 'client')->whereNull('read_at'));
            } elseif ($wantsRead && ! $wantsUnread) {
                $query->whereDoesntHave('messages', static fn (Builder $q) => $q->where('direction', 'client')->whereNull('read_at'));
            }
        }

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);

        match ($sortKey) {
            'title' => $query->orderBy('title', $sortDir)->orderByDesc('id'),
            'contact' => $query->orderBy('contact_name', $sortDir)->orderByDesc('id'),
            'channel' => $query->orderBy('channel', $sortDir)->orderByDesc('id'),
            'unread' => $query->orderBy('unread_count', $sortDir)->orderByDesc('last_message_at'),
            'messages' => $query->orderBy('message_count', $sortDir)->orderByDesc('last_message_at'),
            default => $query->orderByRaw('coalesce(last_message_at, created_at) '.($sortDir === 'asc' ? 'asc' : 'desc'))->orderByDesc('id'),
        };

        $items = $query
            ->with(['messages' => static fn ($q) => $q->latest('sent_at')->latest('id')->limit(1)])
            ->forPage($page, $perPage)
            ->get();

        $names = $this->directory->displayNames($organization->id);
        $rows = [];
        foreach ($items as $c) {
            /** @var Conversation $c */
            $latest = $c->messages->first();
            $unread = (int) ($c->getAttribute('unread_count') ?? 0);
            $rows[] = [
                'id' => $c->id,
                'title' => $c->title,
                'contact_name' => $c->contact_name,
                'contact' => $c->contact,
                'channel' => $c->channel,
                'topic' => $c->topic ?? '—',
                'stage' => $c->stage ?? '—',
                'owner' => $c->owner_id !== null ? ($names[$c->owner_id] ?? '—') : 'Unassigned',
                'messages' => (int) ($c->getAttribute('message_count') ?? 0),
                'unread' => $unread,
                'read_state' => $unread > 0 ? 'Unread' : 'Read',
                'snippet' => $latest instanceof ConversationMessage ? $latest->body : ($c->summary ?? ''),
                'updated' => ($c->last_message_at ?? $c->created_at)->toIso8601String(),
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
                    'channel' => $channelFacets,
                    'read_state' => [
                        ['value' => 'Unread', 'count' => $unreadCountAll],
                        ['value' => 'Read', 'count' => max(0, $totalAll - $unreadCountAll)],
                    ],
                ],
            ],
        ];
    }

    /** @return array{rows: list<array<string, mixed>>, serverState: array<string, mixed>} */
    public function mailQueue(Organization $organization, Request $request): array
    {
        $active = $request->string('view', 'inbox')->toString() === 'queue';
        $page = $active ? max(1, $request->integer('page', 1)) : 1;
        $perPage = $active ? max(5, min(100, $request->integer('per_page', 20))) : 20;
        $search = $active ? trim($request->string('search')->toString()) : '';
        $sortKey = $active ? $request->string('sort', 'send_after')->toString() : 'send_after';
        $sortDir = $active && $request->string('dir')->toString() === 'asc' ? 'asc' : 'desc';
        $rawFilters = $active ? $request->input('filters', []) : [];
        $filters = is_array($rawFilters) ? $this->normalizeFilters($rawFilters) : [];

        $baseQuery = MailQueueItem::query()->where('organization_id', $organization->id);
        $statusFacets = (clone $baseQuery)
            ->toBase()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->map(static fn (object $r): array => ['value' => (string) $r->status, 'count' => (int) $r->aggregate])
            ->values()
            ->all();

        $query = clone $baseQuery;
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(static function (Builder $q) use ($like): void {
                $q->where('recipient', 'like', $like)
                    ->orWhere('provider_ref', 'like', $like)
                    ->orWhere('status', 'like', $like);
            });
        }

        if (! empty($filters['status'])) {
            $query->whereIn('status', $filters['status']);
        }

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);

        match ($sortKey) {
            'recipient' => $query->orderBy('recipient', $sortDir)->orderByDesc('id'),
            'status' => $query->orderBy('status', $sortDir)->orderByDesc('id'),
            'sent_at' => $query->orderBy('sent_at', $sortDir)->orderByDesc('id'),
            default => $query->orderBy('send_after', $sortDir)->orderByDesc('id'),
        };

        $items = $query->forPage($page, $perPage)->get();
        $versionIds = array_values(array_unique($items->pluck('version_id')->map(static fn ($id): int => (int) $id)->all()));
        $mailed = $versionIds === [] ? [] : $this->revisions->find($organization->id, $versionIds);

        $rows = [];
        foreach ($items as $item) {
            /** @var MailQueueItem $item */
            $rows[] = [
                'id' => $item->id,
                'document_title' => ($mailed[$item->version_id] ?? null)->title ?? 'Document',
                'revision' => ($mailed[$item->version_id] ?? null)->revision ?? 0,
                'recipient' => $item->recipient,
                'status' => $item->status,
                'provider_ref' => $item->provider_ref ?? '—',
                'send_after' => $item->send_after->toIso8601String(),
                'sent_at' => $item->sent_at?->toIso8601String(),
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
                    'status' => $statusFacets,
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
