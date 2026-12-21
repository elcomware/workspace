<?php

namespace Modules\Media\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Canonical storage layout and content-hash deduplication within a space.
 *
 * Original files (private disk `local`, root `storage/app/private`):
 *   {org}/{space-key}/{yyyy}/{mm}/{ulid}/v{n}/{sanitised-name}
 *
 * Derived renditions (private disk `local`):
 *   {org}/{space-key}/{yyyy}/{mm}/{ulid}/renditions/{preset}.webp
 *
 * Public published website renditions (public disk `public`, served via symlink):
 *   media/{org}/{space-key}/{ulid}/{preset}.webp
 */
final class MediaStorage
{
    public const string PRIVATE_DISK = 'local';

    public const string PUBLIC_DISK = 'public';

    public function originalKey(int $orgId, string $spaceKey, string $ulid, int $revision, string $originalName, ?string $yyyy = null, ?string $mm = null): string
    {
        $year = $yyyy ?? now()->format('Y');
        $month = $mm ?? now()->format('m');
        $safeSpace = $this->sanitizeSegment($spaceKey, 'shared');
        $safeName = $this->sanitizeFilename($originalName);

        return "{$orgId}/{$safeSpace}/{$year}/{$month}/{$ulid}/v{$revision}/{$safeName}";
    }

    public function renditionKey(int $orgId, string $spaceKey, string $ulid, string $preset, ?string $yyyy = null, ?string $mm = null): string
    {
        $year = $yyyy ?? now()->format('Y');
        $month = $mm ?? now()->format('m');
        $safeSpace = $this->sanitizeSegment($spaceKey, 'shared');
        $safePreset = $this->sanitizeSegment($preset, 'thumb_320');

        return "{$orgId}/{$safeSpace}/{$year}/{$month}/{$ulid}/renditions/{$safePreset}.webp";
    }

    public function publicRenditionKey(int $orgId, string $spaceKey, string $ulid, string $preset): string
    {
        $safeSpace = $this->sanitizeSegment($spaceKey, 'website');
        $safePreset = $this->sanitizeSegment($preset, 'thumb_640');

        return "media/{$orgId}/{$safeSpace}/{$ulid}/{$safePreset}.webp";
    }

    /** media/{org}/{space}/{ulid}/{preset}.{ext}: the only shape allowed on the public disk. */
    public function publicCopyKey(int $orgId, string $spaceKey, string $ulid, string $preset, string $ext): string
    {
        $safeSpace = $this->sanitizeSegment($spaceKey, 'website');
        $safePreset = $this->sanitizeSegment($preset, 'original');
        $safeExt = preg_replace('/[^a-z0-9]/', '', strtolower($ext)) ?: 'bin';

        return "media/{$orgId}/{$safeSpace}/{$ulid}/{$safePreset}.{$safeExt}";
    }

    /**
     * Within-space SHA-256 dedupe: returns the existing item_id, asset_id,
     * object_key and ulid when identical bytes already live in the same org
     * and space on disk (respecting UNIQUE(org, disk, object_key) and
     * UNIQUE(org, asset_id)).
     *
     * @return array{item_id: int, asset_id: int, object_key: string, ulid: string}|null
     */
    public function findDuplicateInSpace(int $orgId, int $libraryId, string $sha256): ?array
    {
        if ($sha256 === '') {
            return null;
        }

        $row = DB::table('media_items as mi')
            ->join('media_versions as mv', 'mv.item_id', '=', 'mi.id')
            ->join('assets as a', 'a.id', '=', 'mv.asset_id')
            ->where('mi.organization_id', $orgId)
            ->where('mi.library_id', $libraryId)
            ->whereNull('mi.trashed_at')
            ->where('a.sha256', $sha256)
            ->orderBy('a.id')
            ->first(['mi.id as item_id', 'a.id as asset_id', 'a.disk', 'a.object_key', 'a.ulid']);

        if ($row === null) {
            return null;
        }

        $diskName = $row->disk === 'private' ? self::PRIVATE_DISK : (string) $row->disk;
        $key = (string) $row->object_key;
        if (! Storage::disk($diskName)->exists($key)) {
            return null;
        }

        return [
            'item_id' => (int) $row->item_id,
            'asset_id' => (int) $row->asset_id,
            'object_key' => $key,
            'ulid' => is_string($row->ulid) && $row->ulid !== '' ? $row->ulid : (string) Str::ulid(),
        ];
    }

    /**
     * Normalises legacy `'private'` disk alias to `'local'`.
     */
    public function normalizeDisk(string $disk): string
    {
        return $disk === 'private' ? self::PRIVATE_DISK : $disk;
    }

    public function sanitizeFilename(string $name): string
    {
        $base = pathinfo($name, PATHINFO_FILENAME);
        $ext = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
        $slug = Str::slug($base);
        if ($slug === '') {
            $slug = 'file';
        }
        $slug = substr($slug, 0, 68);
        $safeExt = preg_replace('/[^a-z0-9]/', '', $ext) ?? '';

        return $safeExt !== '' ? $slug.'.'.substr($safeExt, 0, 10) : $slug;
    }

    private function sanitizeSegment(string $segment, string $fallback): string
    {
        $clean = strtolower((string) preg_replace('/[^a-zA-Z0-9_-]/', '-', trim($segment)));
        $clean = trim($clean, '-_');

        return $clean !== '' ? substr($clean, 0, 48) : $fallback;
    }
}
