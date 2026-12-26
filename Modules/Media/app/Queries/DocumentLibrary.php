<?php

namespace Modules\Media\Queries;

use App\Contracts\Access\AccessControl;
use App\Contracts\Sales\ClientAccounts;
use App\Contracts\Sales\ClientCorrespondence;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaVersion;

/**
 * The Documents screen: every file version in the libraries the user owns,
 * with their share state, the folders they can file into, and (with
 * sales access) the organisation's proposals as commercial documents.
 */
final class DocumentLibrary
{
    public function __construct(
        private readonly OwnedLibraries $libraries,
        private readonly ClientCorrespondence $correspondence,
        private readonly ClientAccounts $accounts,
        private readonly AccessControl $access,
        private readonly QueryMediaUsage $usage,
    ) {}

    /**
     * @param  list<int>|null  $libraryIds  Limit to these libraries (all owned libraries when null).
     * @return array{documents: list<array<string, mixed>>, folders: list<array<string, mixed>>, proposals: list<array<string, mixed>>|null}
     */
    public function forUser(User $actor, ?array $libraryIds = null): array
    {
        $query = $this->libraries->forUser($actor)->orderBy('title')->orderBy('id');
        if ($libraryIds !== null) {
            $query->whereIn('id', $libraryIds);
        }
        $libraries = $query->get(['id', 'organization_id', 'title']);
        $ids = $libraries->pluck('id')->all();
        $titles = $libraries->pluck('title', 'id')->all();

        $folders = MediaFolder::query()
            ->whereIn('library_id', $ids)
            ->whereNull('trashed_at')
            ->orderBy('position')->orderBy('id')
            ->get(['id', 'library_id', 'parent_id', 'name']);
        $byId = $folders->keyBy('id');
        $path = static function (MediaFolder $folder) use ($byId): string {
            $parts = [$folder->name];
            $parent = $folder->parent_id;
            $guard = 0;
            while ($parent !== null && $guard++ < 20) {
                $p = $byId->get($parent);
                if (! $p instanceof MediaFolder) {
                    break;
                }
                array_unshift($parts, $p->name);
                $parent = $p->parent_id;
            }

            return implode(' / ', $parts);
        };

        $items = MediaItem::query()
            ->whereIn('library_id', $ids)
            ->whereNull('trashed_at')
            ->with('currentVersion')
            ->orderByDesc('updated_at')->orderByDesc('id')
            ->limit(500)
            ->get();

        $versionIds = $items->pluck('current_version_id')->filter()->values()->all();
        $shared = $versionIds === [] ? [] : DB::table('media_shares')
            ->whereIn('version_id', $versionIds)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->distinct()
            ->pluck('version_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $documents = [];
        foreach ($items as $item) {
            $folder = $byId->get($item->folder_id);
            $version = $item->currentVersion;
            $documents[] = [
                'id' => $item->id,
                'title' => $item->title,
                'kind' => $item->kind,
                'status' => $item->status,
                'library_id' => $item->library_id,
                'library' => $titles[$item->library_id] ?? '',
                'folder_id' => $item->folder_id,
                'folder' => $folder instanceof MediaFolder ? $path($folder) : '',
                'revision' => $version?->revision,
                'created' => ($version !== null ? $version->created_at : $item->created_at)?->toIso8601String(),
                'shared' => $item->current_version_id !== null && in_array($item->current_version_id, $shared, true),
            ];
        }

        $folderRows = [];
        foreach ($folders as $folder) {
            $folderRows[] = [
                'id' => $folder->id,
                'library_id' => $folder->library_id,
                'label' => ($titles[$folder->library_id] ?? '').' · '.$path($folder),
            ];
        }

        return [
            'documents' => $documents,
            'folders' => $folderRows,
            'proposals' => $this->proposals($actor, $libraries->first()),
        ];
    }

    /** @return list<array<string, mixed>>|null Null when the user may not see proposals. */
    private function proposals(User $actor, ?MediaLibrary $library): ?array
    {
        if (! $library instanceof MediaLibrary) {
            return null;
        }
        $organization = Organization::query()->find($library->organization_id);
        if (! $organization instanceof Organization || ! $this->access->hasPermission($actor, $organization, 'sales.proposals.view')) {
            return null;
        }

        $names = $this->accounts->names($organization->id);
        $rows = [];
        foreach ($this->correspondence->proposals($organization->id) as $proposal) {
            $rows[] = [
                'id' => $proposal->id,
                'title' => $proposal->title,
                'client' => $names[$proposal->accountId] ?? '',
                'status' => $proposal->status,
                'amount' => $proposal->total(),
                'currency' => $proposal->currency,
                'valid_until' => $proposal->validUntil,
                'slug' => $organization->slug,
            ];
        }

        return $rows;
    }

    /**
     * Server-mode DataTable payload for the Media library and folder browser,
     * enriched with file metadata, preview/download URLs, versions, tags and
     * live usage rows from the `media_usage` view.
     *
     * @param  list<int>|null  $libraryIds
     * @param  Builder<MediaItem>|null  $matching
     * @return array{rows: list<array<string, mixed>>, serverState: array<string, mixed>, summary: array{total: int, shared: int, approved: int, totalBytes: int}}
     */
    public function tableForUser(User $actor, Request $request, ?array $libraryIds = null, ?int $folderId = null, ?Builder $matching = null): array
    {
        $libQuery = $this->libraries->forUser($actor)->orderBy('title')->orderBy('id');
        if ($libraryIds !== null) {
            $libQuery->whereIn('id', $libraryIds);
        }
        $libraries = $libQuery->get(['id', 'organization_id', 'title']);
        $ids = $libraries->pluck('id')->all();
        $titles = $libraries->pluck('title', 'id')->all();
        $organizationIds = $libraries->pluck('organization_id', 'id');

        if ($ids === []) {
            return [
                'rows' => [],
                'serverState' => [
                    'total' => 0,
                    'page' => 1,
                    'perPage' => 20,
                    'sort' => ['key' => 'updated_at', 'dir' => 'desc'],
                    'filters' => [],
                    'facets' => [],
                ],
                'summary' => ['total' => 0, 'shared' => 0, 'approved' => 0, 'totalBytes' => 0],
            ];
        }

        $folders = MediaFolder::query()
            ->whereIn('library_id', $ids)
            ->whereNull('trashed_at')
            ->get(['id', 'library_id', 'parent_id', 'name']);
        $byId = $folders->keyBy('id');
        $path = static function (MediaFolder $folder) use ($byId): string {
            $parts = [$folder->name];
            $parent = $folder->parent_id;
            $guard = 0;
            while ($parent !== null && $guard++ < 20) {
                $p = $byId->get($parent);
                if (! $p instanceof MediaFolder) {
                    break;
                }
                array_unshift($parts, $p->name);
                $parent = $p->parent_id;
            }

            return implode(' / ', $parts);
        };

        $page = max(1, $request->integer('page', 1));
        $perPage = max(5, min(100, $request->integer('per_page', 20)));
        $search = trim($request->string('search')->toString());
        $sortKey = $request->string('sort', 'updated_at')->toString();
        $sortDir = $request->string('dir')->toString() === 'asc' ? 'asc' : 'desc';
        $rawFilters = $request->input('filters', []);
        $filters = is_array($rawFilters) ? $this->normalizeFilters($rawFilters) : [];

        $baseQuery = MediaItem::query()->whereIn('media_items.library_id', $ids);
        if ($matching !== null) {
            $baseQuery->whereIn('media_items.id', $matching);
        } else {
            $baseQuery->whereNull('media_items.trashed_at');
        }
        if ($folderId !== null) {
            $baseQuery->where('media_items.folder_id', $folderId);
        }

        $summaryTotal = (clone $baseQuery)->count();
        $summaryApproved = (clone $baseQuery)->where('media_items.status', 'ready')->count();
        $sharing = "case when exists(select 1 from media_public_copies c where c.item_id=media_items.id) then 'Published' when exists(select 1 from media_shares s where s.version_id=media_items.current_version_id and s.revoked_at is null and s.expires_at > ?) then 'Shared link' else 'Private' end";
        $summaryPublished = (clone $baseQuery)->whereRaw("($sharing) = ?", [now(), 'Published'])->count();
        $summaryShared = (clone $baseQuery)->whereRaw("($sharing) = ?", [now(), 'Shared link'])->count();
        $summaryBytes = (int) (clone $baseQuery)
            ->leftJoin('media_versions as mv_sum', 'mv_sum.id', '=', 'media_items.current_version_id')
            ->leftJoin('assets as a_sum', 'a_sum.id', '=', 'mv_sum.asset_id')
            ->sum('a_sum.bytes');

        $kindFacets = (clone $baseQuery)
            ->toBase()
            ->selectRaw('media_items.kind as value, count(*) as aggregate')
            ->groupBy('media_items.kind')
            ->orderBy('media_items.kind')
            ->get()
            ->map(static fn (object $r): array => ['value' => (string) $r->value, 'count' => (int) $r->aggregate])
            ->values()
            ->all();

        $statusFacets = (clone $baseQuery)
            ->toBase()
            ->selectRaw('media_items.status as value, count(*) as aggregate')
            ->groupBy('media_items.status')
            ->orderBy('media_items.status')
            ->get()
            ->map(static fn (object $r): array => ['value' => (string) $r->value, 'count' => (int) $r->aggregate])
            ->values()
            ->all();

        $libraryFacets = (clone $baseQuery)
            ->toBase()
            ->selectRaw('media_items.library_id as value, count(*) as aggregate')
            ->groupBy('media_items.library_id')
            ->get()
            ->map(static fn (object $r): array => [
                'value' => (string) ($titles[(int) $r->value] ?? $r->value),
                'count' => (int) $r->aggregate,
            ])
            ->values()
            ->all();

        $query = (clone $baseQuery)
            ->leftJoin('media_versions as mv', 'mv.id', '=', 'media_items.current_version_id')
            ->leftJoin('assets as a', 'a.id', '=', 'mv.asset_id')
            ->leftJoin('media_folders as mf', 'mf.id', '=', 'media_items.folder_id')
            ->leftJoin('media_libraries as ml', 'ml.id', '=', 'media_items.library_id')
            ->select([
                'media_items.*',
                'mv.revision as current_revision',
                'mv.change_note as current_note',
                'mv.width_px as current_width',
                'mv.height_px as current_height',
                'a.original_name as asset_name',
                'a.media_type as asset_type',
                'a.bytes as asset_bytes',
            ]);

        if ($matching === null && $search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(static function (Builder $q) use ($like): void {
                $q->where('media_items.title', 'like', $like)
                    ->orWhere('a.original_name', 'like', $like)
                    ->orWhere('mf.name', 'like', $like)
                    ->orWhere('ml.title', 'like', $like);
            });
        }

        if (! empty($filters['kind'])) {
            $query->whereIn('media_items.kind', $filters['kind']);
        }
        if (! empty($filters['status'])) {
            $query->whereIn('media_items.status', $filters['status']);
        }
        if (! empty($filters['library'])) {
            $matchedIds = [];
            foreach ($titles as $libId => $libTitle) {
                if (in_array($libTitle, $filters['library'], true) || in_array((string) $libId, $filters['library'], true)) {
                    $matchedIds[] = $libId;
                }
            }
            $query->whereIn('media_items.library_id', $matchedIds === [] ? [-1] : $matchedIds);
        }
        if (! empty($filters['shared'])) {
            $query->where(function ($q) use ($filters, $sharing): void {
                foreach ($filters['shared'] as $label) {
                    $q->orWhereRaw("($sharing) = ?", [now(), $label === 'Shared' ? 'Shared link' : $label]);
                }
            });
        }

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);

        match ($sortKey) {
            'title' => $query->orderBy('media_items.title', $sortDir)->orderByDesc('media_items.id'),
            'bytes' => $query->orderBy('a.bytes', $sortDir)->orderByDesc('media_items.id'),
            'revision' => $query->orderBy('mv.revision', $sortDir)->orderByDesc('media_items.id'),
            'status' => $query->orderBy('media_items.status', $sortDir)->orderByDesc('media_items.id'),
            'kind' => $query->orderBy('media_items.kind', $sortDir)->orderByDesc('media_items.id'),
            default => $query->orderBy('media_items.updated_at', $sortDir)->orderByDesc('media_items.id'),
        };

        $items = $query->with(['tags:id,label', 'versions' => static fn ($q) => $q->with('asset:id,original_name,media_type,bytes')->orderByDesc('revision')])
            ->forPage($page, $perPage)
            ->get();

        $versionIds = $items->pluck('current_version_id')->filter()->values()->all();
        $published = DB::table('media_public_copies')->whereIn('item_id', $items->pluck('id'))->pluck('item_id')->flip();
        $sharedIds = $versionIds === [] ? [] : DB::table('media_shares')
            ->whereIn('version_id', $versionIds)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->distinct()
            ->pluck('version_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $holdItemIds = $items->isEmpty() ? [] : DB::table('media_holds')
            ->whereIn('item_id', $items->pluck('id')->all())
            ->whereNull('released_at')
            ->distinct()
            ->pluck('item_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $itemIdsByOrganization = [];
        foreach ($items as $item) {
            if ((int) $organizationIds->get($item->library_id) === $item->organization_id) {
                $itemIdsByOrganization[$item->organization_id][] = $item->id;
            }
        }
        $usageByItem = $this->usage->forPage($itemIdsByOrganization);

        $rows = [];
        foreach ($items as $item) {
            $folder = $byId->get($item->folder_id);
            $usages = $usageByItem[$item->organization_id][$item->id] ?? [];
            $mediaType = (string) ($item->getAttribute('asset_type') ?? 'application/octet-stream');
            $isImage = str_starts_with($mediaType, 'image/') && $mediaType !== 'image/svg+xml';
            $isPdf = $mediaType === 'application/pdf';
            $versions = [];
            foreach ($item->versions as $version) {
                /** @var MediaVersion $version */
                $versions[] = [
                    'id' => $version->id,
                    'revision' => $version->revision,
                    'note' => $version->change_note,
                    'filename' => $version->asset->original_name ?? 'file',
                    'media_type' => $version->asset->media_type ?? 'application/octet-stream',
                    'bytes' => (int) ($version->asset->bytes ?? 0),
                    'created_at' => $version->created_at?->toIso8601String(),
                ];
            }
            $isShared = $item->current_version_id !== null && in_array($item->current_version_id, $sharedIds, true);
            $rows[] = [
                'id' => $item->id,
                'title' => $item->title,
                'kind' => $item->kind,
                'status' => $item->status,
                'library_id' => $item->library_id,
                'library' => $titles[$item->library_id] ?? '',
                'folder_id' => $item->folder_id,
                'folder' => $folder instanceof MediaFolder ? $path($folder) : '',
                'revision' => $item->getAttribute('current_revision') !== null ? (int) $item->getAttribute('current_revision') : null,
                'note' => $item->getAttribute('current_note'),
                'width_px' => $item->getAttribute('current_width') !== null ? (int) $item->getAttribute('current_width') : null,
                'height_px' => $item->getAttribute('current_height') !== null ? (int) $item->getAttribute('current_height') : null,
                'filename' => (string) ($item->getAttribute('asset_name') ?? ''),
                'media_type' => $mediaType,
                'bytes' => (int) ($item->getAttribute('asset_bytes') ?? 0),
                'shared' => $isShared,
                'shared_label' => $published->has($item->id) ? 'Published' : ($isShared ? 'Shared link' : 'Private'),
                'has_hold' => in_array($item->id, $holdItemIds, true),
                'is_image' => $isImage,
                'is_pdf' => $isPdf,
                'preview_url' => route('media.items.preview', ['item' => $item->id]),
                'download_url' => route('media.items.download', ['item' => $item->id]),
                'usage_count' => count($usages),
                'usages' => $usages,
                'versions' => $versions,
                'tags' => $item->tags->pluck('label')->values()->all(),
                'updated_at' => $item->updated_at?->toIso8601String(),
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
                    'kind' => $kindFacets,
                    'status' => $statusFacets,
                    'library' => $libraryFacets,
                    'shared' => [
                        ['value' => 'Published', 'count' => $summaryPublished], ['value' => 'Shared link', 'count' => $summaryShared],
                        ['value' => 'Private', 'count' => max(0, $summaryTotal - $summaryShared - $summaryPublished)],
                    ],
                ],
            ],
            'summary' => [
                'total' => $summaryTotal,
                'shared' => $summaryShared,
                'approved' => $summaryApproved,
                'totalBytes' => $summaryBytes,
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
