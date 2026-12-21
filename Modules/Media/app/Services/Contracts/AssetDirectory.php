<?php

namespace Modules\Media\Services\Contracts;

use App\Contracts\Media\MediaAsset;
use App\Contracts\Media\MediaAssets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Models\Asset;
use Modules\Media\Services\MediaStorage;
use Symfony\Component\HttpFoundation\Response;

final class AssetDirectory implements MediaAssets
{
    public function exists(int $organizationId, int $assetId): bool
    {
        return Asset::query()->where('organization_id', $organizationId)->whereKey($assetId)->exists();
    }

    public function find(int $organizationId, array $assetIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $assetIds))));
        if ($ids === []) {
            return [];
        }

        $publicUrls = $this->publicUrlsFor($organizationId, $ids);
        $found = [];
        foreach (Asset::query()->where('organization_id', $organizationId)->whereIn('id', $ids)->get() as $asset) {
            $found[$asset->id] = $this->describe($asset, $publicUrls[$asset->id] ?? null);
        }

        return $found;
    }

    public function recent(int $organizationId, int $limit = 50): array
    {
        $assets = Asset::query()
            ->where('organization_id', $organizationId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $assetIds = array_values(array_map(static fn (Asset $a): int => $a->id, $assets->all()));
        $publicUrls = $this->publicUrlsFor($organizationId, $assetIds);

        return array_values($assets
            ->map(fn (Asset $asset): MediaAsset => $this->describe($asset, $publicUrls[$asset->id] ?? null))
            ->all());
    }

    public function publicUrl(int $organizationId, int $assetId): ?string
    {
        return $this->publicUrlsFor($organizationId, [$assetId])[$assetId] ?? null;
    }

    /**
     * @param  list<int>  $assetIds
     * @return array<int, string>
     */
    private function publicUrlsFor(int $organizationId, array $assetIds): array
    {
        if ($assetIds === []) {
            return [];
        }

        $rows = DB::table('media_versions as mv')
            ->join('media_public_copies as pc', function ($join): void {
                $join->on('pc.version_id', '=', 'mv.id')->whereIn('pc.preset', ['original', 'thumb_640']);
            })
            ->where('mv.organization_id', $organizationId)
            ->whereIn('mv.asset_id', $assetIds)
            ->orderByRaw("case when pc.preset = 'original' then 0 else 1 end")
            ->orderByDesc('pc.id')
            ->get(['mv.asset_id', 'pc.public_path']);

        $out = [];
        foreach ($rows as $row) {
            $aid = (int) $row->asset_id;
            if (! isset($out[$aid]) && is_string($row->public_path) && $row->public_path !== '') {
                $out[$aid] = Storage::disk('public')->url($row->public_path);
            }
        }

        return $out;
    }

    private function describe(Asset $asset, ?string $publicUrl = null): MediaAsset
    {
        return new MediaAsset($asset->id, $asset->original_name, $asset->media_type, $asset->bytes, $asset->scan_status, $publicUrl);
    }

    public function availableForClient(int $organizationId, int $projectId, int $assetId): bool
    {
        $file = DB::table('media_versions as v')->join('media_items as i', 'i.id', '=', 'v.item_id')
            ->join('media_libraries as l', 'l.id', '=', 'i.library_id')
            ->join('media_folders as f', 'f.id', '=', 'i.folder_id')
            ->where('i.organization_id', $organizationId)->where('v.asset_id', $assetId)
            ->where('l.scope_type', 'project')->where('l.scope_id', $projectId)
            ->whereNull('l.archived_at')->whereNull('i.trashed_at')->whereNull('f.trashed_at')
            ->first(['f.path', 'f.library_id']);
        if (! $file) {
            return false;
        }
        $ancestors = array_filter(explode('/', (string) $file->path));

        return $ancestors !== [] && ! DB::table('media_folders')->where('library_id', $file->library_id)
            ->whereIn('id', $ancestors)->where(fn ($q) => $q->whereRaw("lower(name) = 'internal'")->orWhereNotNull('trashed_at'))->exists();
    }

    public function download(int $organizationId, int $assetId): Response
    {
        $asset = Asset::where('organization_id', $organizationId)->where('scan_status', 'clean')->findOrFail($assetId);
        $disk = Storage::disk(app(MediaStorage::class)->normalizeDisk($asset->disk));
        abort_unless($disk->exists($asset->object_key), 404);

        return $disk->download($asset->object_key, $asset->original_name, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
