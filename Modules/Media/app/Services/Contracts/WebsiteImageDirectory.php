<?php

namespace Modules\Media\Services\Contracts;

use App\Contracts\Media\PublishedWebsiteImages;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Services\MediaStorage;

final class WebsiteImageDirectory implements PublishedWebsiteImages
{
    public function __construct(private readonly MediaStorage $storage) {}

    public function find(int $organizationId, array $versionIds): array
    {
        if ($versionIds === []) {
            return [];
        }
        $rows = DB::table('media_public_copies as p')
            ->join('media_versions as v', fn ($join) => $join->on('v.id', '=', 'p.version_id')->on('v.organization_id', '=', 'p.organization_id'))
            ->join('media_items as i', fn ($join) => $join->on('i.id', '=', 'p.item_id')->on('i.organization_id', '=', 'p.organization_id')->on('i.id', '=', 'v.item_id')->on('i.current_version_id', '=', 'v.id'))
            ->join('media_libraries as l', fn ($join) => $join->on('l.id', '=', 'p.library_id')->on('l.organization_id', '=', 'p.organization_id')->on('l.id', '=', 'i.library_id'))
            ->leftJoin('media_folders as f', fn ($join) => $join->on('f.id', '=', 'i.folder_id')->on('f.organization_id', '=', 'i.organization_id')->on('f.library_id', '=', 'l.id'))
            ->join('assets as a', fn ($join) => $join->on('a.id', '=', 'v.asset_id')->on('a.organization_id', '=', 'p.organization_id'))
            ->where('p.organization_id', $organizationId)->whereIn('v.id', $versionIds)->where('p.preset', 'original')
            ->where('l.code', 'website')->where('l.classification', 'publishable')->where('l.visibility', 'public-capable')
            ->where('l.restricted_root', false)->whereNull('l.archived_at')->whereNull('l.scope_type')
            ->whereNull('i.trashed_at')->where(fn (Builder $q) => $q->whereNull('i.folder_id')->orWhere(fn (Builder $folder) => $folder->whereNotNull('f.id')->whereNull('f.trashed_at')))
            ->where('i.kind', 'image')->where('a.scan_status', 'clean')->where('a.media_type', 'like', 'image/%')
            ->whereColumn('a.media_type', 'p.media_type')->whereColumn('a.sha256', 'p.sha256')->whereColumn('a.bytes', 'p.bytes')
            ->get(['v.id as version_id', 'i.id as item_id', 'i.title', 'a.id as asset_id', 'a.ulid', 'a.object_key', 'p.public_path']);
        $result = [];
        foreach ($rows as $row) {
            if (! is_string($row->ulid) || preg_match('/\A[0-9A-HJKMNP-TV-Z]{26}\z/i', $row->ulid) !== 1 || ! is_string($row->object_key) || ! is_string($row->public_path)) {
                continue;
            }
            $extension = strtolower(pathinfo($row->object_key, PATHINFO_EXTENSION));
            if ($extension === '' || $row->public_path !== $this->storage->publicCopyKey($organizationId, 'website', $row->ulid, 'original', $extension)) {
                continue;
            }
            $url = Storage::disk(MediaStorage::PUBLIC_DISK)->url($row->public_path);
            $result[(int) $row->version_id] = ['id' => (int) $row->item_id, 'asset_id' => (int) $row->asset_id, 'version_id' => (int) $row->version_id, 'title' => (string) $row->title, 'public_url' => $url, 'url' => $url];
        }

        return $result;
    }
}
