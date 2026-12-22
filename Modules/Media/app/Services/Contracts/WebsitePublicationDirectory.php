<?php

namespace Modules\Media\Services\Contracts;

use App\Contracts\Media\PublishedWebsiteDocument;
use App\Contracts\Media\PublishedWebsiteDocuments;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use Modules\Media\Queries\OwnedLibraries;
use Modules\Media\Services\MediaStorage;

final class WebsitePublicationDirectory implements PublishedWebsiteDocuments
{
    private const int MAX_BYTES = 4 * 1024 * 1024;

    private const array TYPES = [
        'application/pdf' => 'pdf',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
    ];

    public function __construct(private readonly OwnedLibraries $libraries, private readonly MediaStorage $storage) {}

    public function choices(User $actor, int $organizationId): array
    {
        $choices = [];
        foreach ($this->documents($actor, $organizationId)->orderByDesc('v.id')->limit(50)->get(['v.id', 'i.title', 'a.original_name', 'p.media_type', 'p.bytes']) as $row) {
            $choices[] = [
                'versionId' => (int) $row->id,
                'name' => $this->name((string) $row->original_name, (string) $row->media_type),
                'title' => (string) $row->title,
                'bytes' => (int) $row->bytes,
            ];
        }

        return $choices;
    }

    public function read(User $actor, int $organizationId, int $versionId): ?PublishedWebsiteDocument
    {
        $row = $this->documents($actor, $organizationId)->where('v.id', $versionId)->first([
            'a.id as asset_id', 'a.original_name', 'a.ulid', 'a.object_key', 'p.public_path', 'p.bytes', 'p.sha256', 'p.media_type',
        ]);
        if ($row === null || ! is_string($row->ulid) || preg_match('/\A[0-9A-HJKMNP-TV-Z]{26}\z/i', $row->ulid) !== 1
            || ! is_string($row->sha256) || preg_match('/\A[0-9a-f]{64}\z/', $row->sha256) !== 1
            || ! is_string($row->object_key) || ! is_string($row->public_path)) {
            return null;
        }
        $extension = strtolower(pathinfo($row->object_key, PATHINFO_EXTENSION));
        if ($extension !== (self::TYPES[(string) $row->media_type] ?? null)
            || $row->public_path !== $this->storage->publicCopyKey($organizationId, 'website', $row->ulid, 'original', $extension)) {
            return null;
        }

        try {
            $stream = Storage::disk(MediaStorage::PUBLIC_DISK)->readStream($row->public_path);
            if (! is_resource($stream)) {
                return null;
            }
            try {
                $contents = stream_get_contents($stream, self::MAX_BYTES + 1);
            } finally {
                fclose($stream);
            }
        } catch (FilesystemException) {
            return null;
        }
        if (! is_string($contents) || strlen($contents) !== (int) $row->bytes || ! hash_equals($row->sha256, hash('sha256', $contents))) {
            return null;
        }

        return new PublishedWebsiteDocument($versionId, (int) $row->asset_id,
            $this->name((string) $row->original_name, (string) $row->media_type), (string) $row->media_type, $row->sha256, $contents);
    }

    private function documents(User $actor, int $organizationId): Builder
    {
        $query = DB::table('media_public_copies as p')
            ->join('media_versions as v', fn ($join) => $join->on('v.id', '=', 'p.version_id')->on('v.organization_id', '=', 'p.organization_id'))
            ->join('media_items as i', fn ($join) => $join->on('i.id', '=', 'p.item_id')->on('i.organization_id', '=', 'p.organization_id')->on('i.id', '=', 'v.item_id')->on('i.current_version_id', '=', 'v.id'))
            ->join('media_libraries as l', fn ($join) => $join->on('l.id', '=', 'p.library_id')->on('l.organization_id', '=', 'p.organization_id')->on('l.id', '=', 'i.library_id'))
            ->leftJoin('media_folders as f', fn ($join) => $join->on('f.id', '=', 'i.folder_id')->on('f.library_id', '=', 'l.id')->on('f.organization_id', '=', 'l.organization_id'))
            ->join('assets as a', fn ($join) => $join->on('a.id', '=', 'v.asset_id')->on('a.organization_id', '=', 'p.organization_id'))
            ->where('p.organization_id', $organizationId)->where('p.preset', 'original')
            ->where('l.code', 'website')->where('l.classification', 'publishable')->where('l.visibility', 'public-capable')
            ->where('l.restricted_root', false)->whereNull('l.archived_at')->whereNull('l.scope_type')
            ->whereNull('i.trashed_at')->where(fn (Builder $q) => $q->whereNull('i.folder_id')->orWhere(fn (Builder $folder) => $folder->whereNotNull('f.id')->whereNull('f.trashed_at')))
            ->where('a.scan_status', 'clean')->whereIn('p.media_type', array_keys(self::TYPES))
            ->whereColumn('p.media_type', 'a.media_type')->whereColumn('p.bytes', 'a.bytes')->whereColumn('p.sha256', 'a.sha256')
            ->whereBetween('p.bytes', [1, self::MAX_BYTES])
            ->whereIn('l.id', $this->libraries->forUser($actor)->select('media_libraries.id')->toBase());

        return $actor->hasVerifiedEmail() ? $query : $query->whereRaw('1 = 0');
    }

    private function name(string $name, string $type): string
    {
        $basename = pathinfo(str_replace('\\', '/', $name), PATHINFO_FILENAME);
        $clean = preg_replace('/[\p{C}\/]+/u', '', $basename) ?? '';
        $stem = trim(mb_substr($clean, 0, 120), ' .');

        return ($stem !== '' ? $stem : 'document').'.'.self::TYPES[$type];
    }
}
