<?php

namespace Modules\Media\Queries;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Media\Models\MediaCollection;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaTag;

final class BrowseFolders
{
    /** @return array<string, mixed> */
    public function handle(User $actor, MediaLibrary $library, ?int $parentId): array
    {
        Gate::forUser($actor)->authorize('view', $library);
        $parent = $parentId === null ? null : $library->folders()->whereNull('trashed_at')->findOrFail($parentId);
        $folders = $library->folders()->whereNull('trashed_at')->where('parent_id', $parentId)
            ->orderBy('position')->orderBy('id')->paginate(24, ['id', 'name']);

        $tree = $library->folders()
            ->whereNull('trashed_at')
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'parent_id', 'name'])
            ->map(static fn (MediaFolder $f): array => [
                'id' => $f->id,
                'parent_id' => $f->parent_id,
                'name' => $f->name,
            ])
            ->all();

        $items = [];
        if ($parent !== null) {
            $itemModels = MediaItem::query()
                ->where('organization_id', $library->organization_id)
                ->where('library_id', $library->id)
                ->where('folder_id', $parent->id)
                ->whereNull('trashed_at')
                ->with(['currentVersion.asset', 'tags'])
                ->orderBy('title')
                ->orderBy('id')
                ->limit(100)
                ->get();

            $itemIds = $itemModels->pluck('id')->all();

            $usageCounts = [];
            $holdCounts = [];
            $rightsCounts = [];

            if ($itemIds !== []) {
                $usageRows = DB::table('media_usage')
                    ->selectRaw('item_id, count(*) as total')
                    ->where('organization_id', $library->organization_id)
                    ->whereIn('item_id', $itemIds)
                    ->groupBy('item_id')
                    ->get();
                foreach ($usageRows as $row) {
                    $usageCounts[(int) $row->item_id] = (int) $row->total;
                }

                $holdRows = DB::table('media_holds')
                    ->selectRaw('item_id, count(*) as total')
                    ->where('organization_id', $library->organization_id)
                    ->whereIn('item_id', $itemIds)
                    ->whereNull('released_at')
                    ->groupBy('item_id')
                    ->get();
                foreach ($holdRows as $row) {
                    $holdCounts[(int) $row->item_id] = (int) $row->total;
                }

                $versionIds = $itemModels->pluck('current_version_id')->filter()->values()->all();
                if ($versionIds !== []) {
                    $rightsRows = DB::table('media_rights')
                        ->selectRaw('version_id, count(*) as total')
                        ->where('organization_id', $library->organization_id)
                        ->whereIn('version_id', $versionIds)
                        ->whereNull('revoked_at')
                        ->groupBy('version_id')
                        ->get();
                    foreach ($rightsRows as $row) {
                        $rightsCounts[(int) $row->version_id] = (int) $row->total;
                    }
                }
            }

            foreach ($itemModels as $item) {
                $version = $item->currentVersion;
                $asset = $version?->asset;
                $tagLabels = [];
                foreach ($item->tags as $tag) {
                    /** @var MediaTag $tag */
                    $tagLabels[] = $tag->label;
                }

                $items[] = [
                    'id' => $item->id,
                    'title' => $item->title,
                    'kind' => $item->kind,
                    'status' => $item->status,
                    'public_id' => $item->public_id,
                    'retain_until' => $item->retain_until?->toDateString(),
                    'revision' => $version?->revision,
                    'media_type' => $asset?->media_type,
                    'bytes' => $asset?->bytes,
                    'usage_count' => $usageCounts[$item->id] ?? 0,
                    'active_holds_count' => $holdCounts[$item->id] ?? 0,
                    'rights_count' => $item->current_version_id !== null ? ($rightsCounts[$item->current_version_id] ?? 0) : 0,
                    'tags' => $tagLabels,
                ];
            }
        }

        $collections = MediaCollection::query()
            ->where('organization_id', $library->organization_id)
            ->withCount('entries')
            ->orderBy('title')
            ->get()
            ->map(static fn (MediaCollection $c): array => [
                'id' => $c->id,
                'title' => $c->title,
                'entries_count' => (int) ($c->getAttribute('entries_count') ?? 0),
            ])
            ->all();

        $trashedCount = MediaItem::query()
            ->where('organization_id', $library->organization_id)
            ->where('library_id', $library->id)
            ->whereNotNull('trashed_at')
            ->count();

        return [
            'library' => $library->only('id', 'title'),
            'parent' => $parent?->only('id', 'name', 'parent_id'),
            'folders' => $folders,
            'canCreate' => Gate::forUser($actor)->allows('createFolder', $library),
            'tree' => $tree,
            'items' => $items,
            'collections' => $collections,
            'trashedCount' => $trashedCount,
        ];
    }
}
