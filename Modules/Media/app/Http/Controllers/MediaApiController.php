<?php

namespace Modules\Media\Http\Controllers;

use App\Contracts\Access\MemberDirectory;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;
use Modules\Media\Actions\MoveFolder;
use Modules\Media\Actions\MoveMediaItems;
use Modules\Media\Actions\PublishMediaItem;
use Modules\Media\Actions\RenameFolder;
use Modules\Media\Actions\RestoreMedia;
use Modules\Media\Actions\TagMediaItems;
use Modules\Media\Actions\TrashFolder;
use Modules\Media\Classes\FolderName;
use Modules\Media\Exceptions\DuplicateFolder;
use Modules\Media\Models\MediaCollection;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaPublicCopy;
use Modules\Media\Models\MediaTag;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Queries\DocumentLibrary;
use Modules\Media\Queries\OwnedLibraries;
use Modules\Media\Queries\QueryMediaUsage;
use Modules\Media\Services\MediaDoctorService;
use Modules\Media\Services\MediaStorage;
use Modules\Media\Services\SlotAssignments;

/**
 * Lightweight JSON APIs powering the 3-pane Media workspace and reusable MediaPicker:
 * lazy paginated tree, cursor-paginated grid metadata (signed thumbs only, never
 * originals), on-demand inspector, storage health, folder/bulk operations, collections.
 */
final class MediaApiController
{
    public function tree(Request $request, OwnedLibraries $libraries): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $libraryId = $request->filled('library_id') ? $request->integer('library_id') : null;

        if ($libraryId === null) {
            $libs = $libraries->forUser($user)
                ->orderByRaw("case code when 'website' then 0 when 'brand' then 1 when 'shared' then 2 when 'people' then 8 when 'finance' then 9 else 5 end")
                ->orderBy('title')
                ->orderBy('id')
                ->get();

            $spaces = [];
            foreach ($libs as $lib) {
                $itemCount = (int) DB::table('media_items')
                    ->where('library_id', $lib->id)
                    ->whereNull('trashed_at')
                    ->count();
                $totalBytes = (int) DB::table('media_items as mi')
                    ->join('media_versions as mv', 'mv.id', '=', 'mi.current_version_id')
                    ->join('assets as a', 'a.id', '=', 'mv.asset_id')
                    ->where('mi.library_id', $lib->id)
                    ->whereNull('mi.trashed_at')
                    ->sum('a.bytes');
                $folderCount = (int) DB::table('media_folders')
                    ->where('library_id', $lib->id)
                    ->whereNull('trashed_at')
                    ->count();
                $hasRootFolders = DB::table('media_folders')
                    ->where('library_id', $lib->id)
                    ->whereNull('parent_id')
                    ->whereNull('trashed_at')
                    ->exists();

                $spaces[] = [
                    'id' => $lib->id,
                    'key' => $lib->code,
                    'organization_id' => $lib->organization_id,
                    'owner_id' => $lib->owner_id,
                    'team_icon' => $lib->team_icon,
                    'writable' => Gate::forUser($user)->allows('createFolder', $lib),
                    'manageable' => Gate::forUser($user)->allows('manage', $lib),
                    'title' => $lib->title,
                    'module' => (string) ($lib->module ?? 'core'),
                    'classification' => $lib->classification,
                    'visibility' => (string) ($lib->visibility ?? 'private'),
                    'restricted_root' => (bool) ($lib->restricted_root ?? false),
                    'quota_bytes' => (int) ($lib->quota_bytes ?? 5_368_709_120),
                    'item_count' => $itemCount,
                    'total_bytes' => $totalBytes,
                    'folder_count' => $folderCount,
                    'has_children' => $hasRootFolders,
                ];
            }

            $orgIds = $libs->pluck('organization_id')->unique()->all();
            $collections = $orgIds === [] ? [] : MediaCollection::query()
                ->whereIn('organization_id', $orgIds)
                ->orderBy('title')
                ->get(['id', 'title', 'description'])
                ->map(static fn (MediaCollection $c): array => [
                    'id' => $c->id,
                    'title' => $c->title,
                    'description' => $c->description,
                    'item_count' => (int) DB::table('media_collection_entries')->where('collection_id', $c->id)->count(),
                ])
                ->values()
                ->all();

            $trashCount = $libs->isEmpty() ? 0 : (int) DB::table('media_items')
                ->whereIn('library_id', $libs->pluck('id')->all())
                ->whereNotNull('trashed_at')
                ->count();

            $sharedCount = $libs->isEmpty() ? 0 : (int) DB::table('media_items as mi')
                ->whereIn('mi.library_id', $libs->pluck('id')->all())
                ->whereNull('mi.trashed_at')
                ->whereExists(static function ($sub): void {
                    $sub->selectRaw('1')
                        ->from('media_shares')
                        ->whereColumn('media_shares.version_id', 'mi.current_version_id')
                        ->whereNull('media_shares.revoked_at')
                        ->where('media_shares.expires_at', '>', now());
                })
                ->count();

            $tags = $orgIds === [] ? [] : MediaTag::query()
                ->whereIn('organization_id', $orgIds)
                ->orderBy('label')
                ->pluck('label')
                ->values()
                ->all();

            return response()->json([
                'spaces' => $spaces,
                'collections' => $collections,
                'tags' => $tags,
                'trash_count' => $trashCount,
                'shared_count' => $sharedCount,
            ]);
        }

        $library = MediaLibrary::query()->findOrFail($libraryId);
        Gate::forUser($user)->authorize('view', $library);

        $parentId = $request->filled('parent_id') ? $request->integer('parent_id') : null;
        $page = max(1, $request->integer('page', 1));
        $perPage = max(10, min(100, $request->integer('per_page', 50)));

        $parent = null;
        $breadcrumbs = [];
        if ($parentId !== null) {
            $parent = $library->folders()->whereNull('trashed_at')->findOrFail($parentId);
            $ancestorIds = array_values(array_filter(array_map('intval', explode('/', trim($parent->path, '/')))));
            if ($ancestorIds !== []) {
                $ancestors = MediaFolder::query()->where('library_id', $library->id)->whereIn('id', $ancestorIds)->get(['id', 'name'])->keyBy('id');
                foreach ($ancestorIds as $aid) {
                    $node = $ancestors->get($aid);
                    if ($node instanceof MediaFolder) {
                        $breadcrumbs[] = ['id' => $node->id, 'name' => $node->name];
                    }
                }
            }
        }

        $query = $library->folders()
            ->whereNull('trashed_at')
            ->when(
                $parentId === null,
                static fn (Builder $q) => $q->whereNull('parent_id'),
                static fn (Builder $q) => $q->where('parent_id', $parentId),
            )
            ->orderBy('position')
            ->orderBy('id');

        $total = (clone $query)->count();
        $children = $query->forPage($page, $perPage)->get();

        $nodes = [];
        foreach ($children as $child) {
            $prefix = $child->path !== '' ? $child->path : '/'.$child->id.'/';
            $subtreeFolderIds = DB::table('media_folders')
                ->where('library_id', $library->id)
                ->whereNull('trashed_at')
                ->where('path', 'like', $prefix.'%')
                ->pluck('id')
                ->all();

            $itemCount = $subtreeFolderIds === [] ? 0 : (int) DB::table('media_items')
                ->whereIn('folder_id', $subtreeFolderIds)
                ->whereNull('trashed_at')
                ->count();

            $totalBytes = $subtreeFolderIds === [] ? 0 : (int) DB::table('media_items as mi')
                ->join('media_versions as mv', 'mv.id', '=', 'mi.current_version_id')
                ->join('assets as a', 'a.id', '=', 'mv.asset_id')
                ->whereIn('mi.folder_id', $subtreeFolderIds)
                ->whereNull('mi.trashed_at')
                ->sum('a.bytes');

            $hasChildren = DB::table('media_folders')
                ->where('library_id', $library->id)
                ->where('parent_id', $child->id)
                ->whereNull('trashed_at')
                ->exists();

            $nodes[] = [
                'id' => $child->id,
                'library_id' => $child->library_id,
                'parent_id' => $child->parent_id,
                'name' => $child->name,
                'path' => $child->path,
                'depth' => $child->depth,
                'inherit_access' => $child->inherit_access,
                'item_count' => $itemCount,
                'total_bytes' => $totalBytes,
                'has_children' => $hasChildren,
            ];
        }

        return response()->json([
            'library_id' => $library->id,
            'parent_id' => $parentId,
            'breadcrumbs' => $breadcrumbs,
            'folders' => $nodes,
            'page' => $page,
            'total' => $total,
            'has_more' => ($page * $perPage) < $total,
        ]);
    }

    public function items(Request $request, OwnedLibraries $libraries, DocumentLibrary $documents): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $allowedIds = $libraries->forUser($user)->pluck('id')->all();
        $list = $request->input('view') === 'list';
        if ($allowedIds === [] && ! $list) {
            return response()->json(['items' => [], 'next_cursor' => null, 'total' => 0]);
        }

        $scope = $request->string('scope', 'browse')->toString();
        $libraryId = $request->filled('library_id') ? $request->integer('library_id') : null;
        $folderId = $request->filled('folder_id') ? $request->integer('folder_id') : null;
        $collectionId = $request->filled('collection_id') ? $request->integer('collection_id') : null;
        $perPage = max(6, min(60, $request->integer('per_page', 24)));
        $cursor = max(0, $request->integer('cursor', 0));

        if ($libraryId !== null && ! in_array($libraryId, $allowedIds, true)) {
            abort(404);
        }

        $query = MediaItem::query()
            ->whereIn('media_items.library_id', $libraryId !== null ? [$libraryId] : $allowedIds)
            ->leftJoin('media_versions as mv', 'mv.id', '=', 'media_items.current_version_id')
            ->leftJoin('assets as a', 'a.id', '=', 'mv.asset_id')
            ->leftJoin('media_folders as mf', 'mf.id', '=', 'media_items.folder_id')
            ->leftJoin('media_libraries as ml', 'ml.id', '=', 'media_items.library_id')
            ->select([
                'media_items.*',
                'mv.revision as current_revision',
                'mv.width_px as current_width',
                'mv.height_px as current_height',
                'a.original_name as asset_name',
                'a.media_type as asset_type',
                'a.bytes as asset_bytes',
                'mf.name as folder_name',
                'ml.title as library_title',
                'ml.code as library_code',
                'ml.visibility as library_visibility',
            ]);

        if ($scope === 'trash') {
            $query->whereNotNull('media_items.trashed_at');
        } else {
            $query->whereNull('media_items.trashed_at');
        }

        if ($scope === 'shared') {
            $query->whereExists(static function ($sub): void {
                $sub->selectRaw('1')
                    ->from('media_shares')
                    ->whereColumn('media_shares.version_id', 'media_items.current_version_id')
                    ->whereNull('media_shares.revoked_at')
                    ->where('media_shares.expires_at', '>', now());
            });
        }

        if ($scope === 'collection' && $collectionId !== null) {
            $query->whereExists(static function ($sub) use ($collectionId): void {
                $sub->selectRaw('1')
                    ->from('media_collection_entries')
                    ->whereColumn('media_collection_entries.item_id', 'media_items.id')
                    ->where('media_collection_entries.collection_id', $collectionId);
            });
        } elseif ($scope === 'browse' && $folderId !== null) {
            $folder = MediaFolder::query()->whereIn('library_id', $allowedIds)->findOrFail($folderId);
            $includeSub = $request->boolean('recursive', false);
            if ($includeSub) {
                $prefix = $folder->path !== '' ? $folder->path : '/'.$folder->id.'/';
                $query->where('mf.path', 'like', $prefix.'%');
            } else {
                $query->where('media_items.folder_id', $folderId);
            }
        }

        $search = trim($request->string('search')->toString());
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(static function (Builder $q) use ($like): void {
                $q->where('media_items.title', 'like', $like)
                    ->orWhere('a.original_name', 'like', $like)
                    ->orWhere('mf.name', 'like', $like)
                    ->orWhere('ml.title', 'like', $like);
            });
        }

        if ($request->boolean('published_only')) {
            $query->whereIn('media_items.current_version_id', DB::table('media_public_copies')->select('version_id')->whereIn('preset', ['original', 'thumb_640']));
        }
        if ($request->filled('kind')) {
            $query->where('media_items.kind', $request->string('kind')->toString());
        }
        if ($request->filled('status')) {
            $query->where('media_items.status', $request->string('status')->toString());
        }
        if ($request->filled('tag')) {
            $tagLabel = trim(ltrim($request->string('tag')->toString(), '#'));
            $query->whereExists(static function ($sub) use ($tagLabel): void {
                $sub->selectRaw('1')
                    ->from('media_item_tags')
                    ->join('media_tags', 'media_tags.id', '=', 'media_item_tags.tag_id')
                    ->whereColumn('media_item_tags.item_id', 'media_items.id')
                    ->where('media_tags.label', $tagLabel);
            });
        }
        if ($request->filled('uploader')) {
            $query->where('media_items.owner_id', $request->integer('uploader'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('media_items.updated_at', '>=', $request->string('date_from')->toString());
        }
        if ($request->filled('date_to')) {
            $query->whereDate('media_items.updated_at', '<=', $request->string('date_to')->toString());
        }
        if ($request->filled('usage')) {
            $usageMode = $request->string('usage')->toString();
            if ($usageMode === 'used') {
                $query->whereExists(static function ($sub): void {
                    $sub->selectRaw('1')
                        ->from('media_usage')
                        ->whereColumn('media_usage.item_id', 'media_items.id');
                });
            } elseif ($usageMode === 'unused') {
                $query->whereNotExists(static function ($sub): void {
                    $sub->selectRaw('1')
                        ->from('media_usage')
                        ->whereColumn('media_usage.item_id', 'media_items.id');
                });
            }
        }

        if ($list) {
            // Both views use the same scope and filters, before either form of pagination.
            return response()->json($documents->tableForUser(
                $user, $request, $libraryId === null ? null : [$libraryId],
                matching: $query->select('media_items.id'),
            ));
        }

        if ($cursor > 0) {
            $query->where('media_items.id', '<', $cursor);
        }

        $total = (clone $query)->count();
        $rows = $query->orderByDesc('media_items.id')->limit($perPage + 1)->get();
        $hasMore = $rows->count() > $perPage;
        $pageRows = $rows->take($perPage)->values();

        $versionIds = $pageRows->pluck('current_version_id')->filter()->values()->all();
        $renditions = $versionIds === [] ? collect() : DB::table('media_renditions')
            ->whereIn('version_id', $versionIds)
            ->where('job_status', 'ready')
            ->get(['version_id', 'preset'])
            ->groupBy('version_id');

        $sharedVersionIds = $versionIds === [] ? [] : DB::table('media_shares')
            ->whereIn('version_id', $versionIds)
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->distinct()
            ->pluck('version_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $publishedPaths = DB::table('media_public_copies')->whereIn('version_id', $versionIds)->whereIn('preset', ['original', 'thumb_640'])->orderByRaw("case when preset = 'original' then 1 else 0 end")->pluck('public_path', 'version_id');
        // Stable hourly window: the same thumbnail URL is reused across list
        // requests, so the browser cache serves repeat views and filter changes.
        $expires = now()->startOfHour()->addHours(2);
        $items = [];
        foreach ($pageRows as $item) {
            $presets = $renditions->get($item->current_version_id)?->pluck('preset')->all() ?? [];
            $thumbs = [];
            foreach (['thumb_160' => '160', 'thumb_320' => '320', 'thumb_640' => '640'] as $preset => $size) {
                if (in_array($preset, $presets, true)) {
                    $thumbs[$size] = URL::temporarySignedRoute('media.signed.rendition', $expires, [
                        'item' => $item->id,
                        'preset' => $preset,
                    ]);
                }
            }
            $assetType = strtolower((string) ($item->getAttribute('asset_type') ?? 'application/octet-stream'));
            if ($assetType === 'image/svg+xml' && $item->trashed_at === null && $item->current_version_id !== null) {
                $thumbs['svg'] = URL::temporarySignedRoute('media.signed.rendition', $expires, [
                    'item' => $item->id,
                    'preset' => 'svg',
                ]);
            }

            // NEVER return original URLs in the lightweight grid response!
            $items[] = [
                'id' => $item->id,
                'title' => $item->title,
                'kind' => $item->kind,
                'status' => $item->status,
                'library_id' => $item->library_id,
                'library' => (string) ($item->getAttribute('library_title') ?? ''),
                'library_key' => (string) ($item->getAttribute('library_code') ?? ''),
                'visibility' => (string) ($item->getAttribute('library_visibility') ?? 'private'),
                'folder_id' => $item->folder_id,
                'folder' => (string) ($item->getAttribute('folder_name') ?? ''),
                'revision' => $item->getAttribute('current_revision') !== null ? (int) $item->getAttribute('current_revision') : null,
                'filename' => (string) ($item->getAttribute('asset_name') ?? ''),
                'media_type' => (string) ($item->getAttribute('asset_type') ?? 'application/octet-stream'),
                'bytes' => (int) ($item->getAttribute('asset_bytes') ?? 0),
                'width_px' => $item->getAttribute('current_width') !== null ? (int) $item->getAttribute('current_width') : null,
                'height_px' => $item->getAttribute('current_height') !== null ? (int) $item->getAttribute('current_height') : null,
                'shared' => $item->current_version_id !== null && in_array($item->current_version_id, $sharedVersionIds, true),
                'published' => $item->current_version_id !== null && $publishedPaths->has($item->current_version_id),
                'public_url' => $publishedPaths->has($item->current_version_id) ? Storage::disk('public')->url((string) $publishedPaths[$item->current_version_id]) : null,
                'renditions_ready' => $thumbs !== [],
                'thumbs' => $thumbs,
                'trashed' => $item->trashed_at !== null,
                'updated_at' => $item->updated_at?->toIso8601String(),
            ];
        }

        $lastItem = $pageRows->last();

        return response()->json([
            'items' => $items,
            'next_cursor' => $hasMore && $lastItem !== null ? $lastItem->id : null,
            'total' => $total,
        ]);
    }

    public function inspect(Request $request, MediaItem $item, QueryMediaUsage $usage, MemberDirectory $members, MediaStorage $storage, SlotAssignments $slots): JsonResponse
    {
        $library = MediaLibrary::query()->findOrFail($item->library_id);
        Gate::forUser($request->user())->authorize('view', $library);

        $organization = Organization::query()->findOrFail($item->organization_id);
        $names = $members->displayNames($organization->id);
        $currentVersion = $item->current_version_id !== null
            ? MediaVersion::query()->with('asset')->find($item->current_version_id)
            : null;
        $asset = $currentVersion?->asset;

        $expires = now()->addMinutes(15);
        $previewUrl = $item->trashed_at === null && $currentVersion !== null
            ? URL::temporarySignedRoute('media.signed.preview', $expires, ['item' => $item->id])
            : null;
        $downloadUrl = $item->trashed_at === null && $currentVersion !== null
            ? URL::temporarySignedRoute('media.signed.download', $expires, ['item' => $item->id])
            : null;

        $pub = $currentVersion !== null
            ? MediaPublicCopy::query()->where('version_id', $currentVersion->id)->whereIn('preset', ['original', 'thumb_640'])->orderByRaw("case when preset = 'original' then 0 else 1 end")->first()
            : null;
        $slotInfo = $slots->forItem($item, $library, $pub !== null);

        $versions = MediaVersion::query()
            ->where('item_id', $item->id)
            ->with('asset:id,original_name,media_type,bytes,sha256')
            ->orderByDesc('revision')
            ->get()
            ->map(static fn (MediaVersion $v): array => [
                'id' => $v->id,
                'revision' => $v->revision,
                'note' => $v->change_note,
                'filename' => $v->asset->original_name ?? 'file',
                'media_type' => $v->asset->media_type ?? 'application/octet-stream',
                'bytes' => (int) ($v->asset->bytes ?? 0),
                'deduplicated' => (bool) ($v->metadata['deduplicated'] ?? false),
                'created_by' => $v->created_by !== null ? ($names[$v->created_by] ?? 'Member') : 'System',
                'created_at' => $v->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $grants = DB::table('media_grants')
            ->where('organization_id', $organization->id)
            ->where('library_id', $library->id)
            ->whereNull('revoked_at')
            ->where(static function ($q) use ($item): void {
                $q->whereNull('item_id')->orWhere('item_id', $item->id);
            })
            ->limit(25)
            ->get(['id', 'action', 'effect', 'folder_id', 'item_id', 'member_id', 'role_id', 'team_id', 'unit_id'])
            ->map(static fn (object $g): array => [
                'id' => (int) $g->id,
                'action' => (string) $g->action,
                'effect' => (string) $g->effect,
                'scope' => $g->item_id !== null ? 'Item' : ($g->folder_id !== null ? 'Folder' : 'Space'),
                'principal' => $g->member_id !== null
                    ? ($names[(int) $g->member_id] ?? 'Member #'.$g->member_id)
                    : ($g->role_id !== null ? 'Role #'.$g->role_id : ($g->team_id !== null ? 'Team #'.$g->team_id : 'Unit #'.$g->unit_id)),
            ])
            ->values()
            ->all();

        $events = DB::table('media_events')
            ->where('organization_id', $organization->id)
            ->where(static function ($q) use ($item): void {
                $q->where('item_id', $item->id);
            })
            ->orderByDesc('occurred_at')
            ->limit(25)
            ->get(['id', 'action', 'outcome', 'member_id', 'occurred_at', 'context'])
            ->map(static fn (object $e): array => [
                'id' => (int) $e->id,
                'action' => (string) $e->action,
                'outcome' => (string) $e->outcome,
                'actor' => $e->member_id !== null ? ($names[(int) $e->member_id] ?? 'Member') : 'System',
                'occurred_at' => (string) $e->occurred_at,
                'context' => is_string($e->context) ? json_decode($e->context, true) : $e->context,
            ])
            ->values()
            ->all();

        $rights = $currentVersion !== null
            ? DB::table('media_rights')->where('version_id', $currentVersion->id)->whereNull('revoked_at')->first(['rights_holder', 'license', 'permitted_use', 'public_use', 'starts', 'ends'])
            : null;

        $folder = MediaFolder::query()->find($item->folder_id);
        $hasHold = DB::table('media_holds')->where('item_id', $item->id)->whereNull('released_at')->exists();

        return response()->json([
            'id' => $item->id,
            'title' => $item->title,
            'kind' => $item->kind,
            'status' => $item->status,
            'library' => [
                'id' => $library->id,
                'key' => $library->code,
                'title' => $library->title,
                'classification' => $library->classification,
                'visibility' => (string) ($library->visibility ?? 'private'),
                'restricted_root' => (bool) ($library->restricted_root ?? false),
            ],
            'folder' => $folder !== null ? ['id' => $folder->id, 'name' => $folder->name, 'path' => $folder->path] : null,
            'owner' => $names[$item->owner_id] ?? 'Member',
            'preview_url' => $previewUrl,
            'download_url' => $downloadUrl,
            'is_image' => $asset !== null && str_starts_with(strtolower($asset->media_type), 'image/'),
            'is_pdf' => $asset !== null && $asset->media_type === 'application/pdf',
            'is_video' => $asset !== null && str_starts_with($asset->media_type, 'video/'),
            'has_hold' => $hasHold,
            'trashed' => $item->trashed_at !== null,
            'shared' => $currentVersion !== null && DB::table('media_shares')->where('version_id', $currentVersion->id)->whereNull('revoked_at')->where('expires_at', '>', now())->exists(),
            'published' => $pub !== null,
            'stored_at' => $asset === null ? null : [
                'disk' => $storage->normalizeDisk($asset->disk),
                'object_key' => $asset->object_key,
                'ulid' => $asset->ulid,
                'filename' => $asset->original_name,
                'media_type' => $asset->media_type,
                'bytes' => $asset->bytes,
                'sha256' => $asset->sha256,
                'scan_status' => $asset->scan_status,
                'visibility' => $pub !== null ? 'public' : (string) ($library->visibility ?? 'private'),
                'public_path' => $pub?->public_path,
                'public_url' => $pub !== null ? Storage::disk(MediaStorage::PUBLIC_DISK)->url($pub->public_path) : null,
                'deduplicated' => (bool) ($currentVersion->metadata['deduplicated'] ?? false),
                'width_px' => $currentVersion->width_px,
                'height_px' => $currentVersion->height_px,
            ],
            'tags' => $item->tags()->pluck('label')->values()->all(),
            'versions' => $versions,
            'slots' => $slotInfo,
            'usages' => $usage->forItem($organization, $item->id),
            'grants' => $grants,
            'events' => $events,
            'rights' => $rights,
        ]);
    }

    public function storage(Request $request, OwnedLibraries $libraries, MediaDoctorService $doctor): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $visible = $libraries->forUser($user)->when($request->filled('library_id'), fn ($q) => $q->whereKey($request->integer('library_id')))->pluck('organization_id', 'id');
        $orgId = $visible->first();
        if ($orgId === null) {
            return response()->json(['symlink_ok' => false, 'spaces' => [], 'totals' => ['private_bytes' => 0, 'public_bytes' => 0, 'items' => 0, 'issues' => 0]]);
        }

        $report = $doctor->diagnose((int) $orgId, false);
        $spaces = collect($report['spaces'])->filter(fn ($s) => $visible->has($s['id']))->values();
        if ($spaces->count() !== count($report['spaces'])) {
            return response()->json(['spaces' => $spaces, 'symlink_ok' => $report['symlink_ok'], 'orphan_files' => [], 'missing_renditions' => [], 'totals' => ['items' => $spaces->sum('items'), 'private_bytes' => $spaces->sum('bytes') + $spaces->sum('rendition_bytes'), 'public_bytes' => $spaces->where('published_copies', '>', 0)->sum('rendition_bytes'), 'issues' => null]]);
        }

        return response()->json($report);
    }

    public function renameFolder(Request $request, RenameFolder $action, MediaLibrary $library, MediaFolder $folder): RedirectResponse
    {
        $request->validate(['name' => ['required', 'string', 'max:180']]);
        try {
            $action->handle($request->user(), $library, $folder, new FolderName($request->string('name')->toString()));
        } catch (InvalidArgumentException|DuplicateFolder $error) {
            throw ValidationException::withMessages(['name' => $error->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Folder renamed.']);

        return back();
    }

    public function moveFolder(Request $request, MoveFolder $action, MediaLibrary $library, MediaFolder $folder): RedirectResponse
    {
        $request->validate(['parent_id' => ['nullable', 'integer', 'min:1']]);
        $target = $request->filled('parent_id') ? $request->integer('parent_id') : null;
        try {
            $action->handle($request->user(), $library, $folder, $target);
        } catch (DuplicateFolder $error) {
            throw ValidationException::withMessages(['parent_id' => $error->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Folder moved.']);

        return back();
    }

    public function trashFolder(Request $request, TrashFolder $action, MediaLibrary $library, MediaFolder $folder): RedirectResponse
    {
        $trashed = $action->handle($request->user(), $library, $folder, true);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Folder moved to trash ({$trashed} item(s))."]);

        return back();
    }

    public function bulkMove(Request $request, MoveMediaItems $action): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'min:1'],
            'folder_id' => ['required', 'integer', 'min:1'],
        ]);
        $target = MediaFolder::query()->whereNull('trashed_at')->findOrFail((int) $validated['folder_id']);
        $moved = $action->handle($request->user(), array_values(array_map('intval', $validated['ids'])), $target);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Moved {$moved} item(s)."]);

        return back();
    }

    public function bulkTag(Request $request, TagMediaItems $action): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'min:1'],
            'tag' => ['required', 'string', 'max:100'],
        ]);
        $tagged = $action->attach($request->user(), array_values(array_map('intval', $validated['ids'])), $validated['tag']);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Tagged {$tagged} item(s)."]);

        return back();
    }

    public function bulkTrash(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'min:1'],
        ]);
        $items = MediaItem::query()->whereIn('id', $validated['ids'])->whereNull('trashed_at')->get();
        $trashed = 0;
        foreach ($items as $item) {
            $library = MediaLibrary::query()->find($item->library_id);
            if (! $library instanceof MediaLibrary || ! Gate::forUser($request->user())->allows('createFolder', $library)) {
                continue;
            }
            $held = DB::table('media_holds')->where('item_id', $item->id)->whereNull('released_at')->exists();
            if ($held) {
                continue;
            }
            $item->forceFill(['trashed_at' => now(), 'trashed_by' => $library->owner_id, 'status' => 'trashed'])->save();
            $trashed++;
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => "Moved {$trashed} item(s) to trash."]);

        return back();
    }

    public function restore(Request $request, RestoreMedia $action): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:item,folder'],
            'id' => ['required', 'integer', 'min:1'],
        ]);

        if ($validated['type'] === 'folder') {
            $folder = MediaFolder::query()->findOrFail((int) $validated['id']);
            $action->restoreFolder($request->user(), $folder);
        } else {
            $item = MediaItem::query()->findOrFail((int) $validated['id']);
            $action->restoreItem($request->user(), $item);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Restored from trash.']);

        return back();
    }

    public function publish(Request $request, PublishMediaItem $action, MediaItem $item): RedirectResponse
    {
        if ($request->boolean('withdraw', false)) {
            $action->withdraw($request->user(), $item);
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Withdrew public rendition.']);
        } else {
            $action->publish($request->user(), $item);
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Published rendition to public storage.']);
        }

        return back();
    }

    public function storeCollection(Request $request, OwnedLibraries $libraries): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);
        $library = $libraries->forUser($request->user())->firstOrFail();
        MediaCollection::create([
            'organization_id' => $library->organization_id,
            'title' => trim($validated['title']),
            'owner_id' => $library->owner_id,
            'description' => isset($validated['description']) ? trim($validated['description']) : null,
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Collection created.']);

        return back();
    }
}
