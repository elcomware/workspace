<?php

namespace Modules\Media\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\FilesystemException;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaPublicCopy;
use RuntimeException;

/**
 * Checks that every file sits where it belongs: originals private and in the
 * canonical layout, public copies only for published items of public-capable
 * spaces, static chrome in public/, and every required slot filled.
 */
final class PlacementAudit
{
    /** Static chrome that may live in public/ (and may also exist in the library). */
    private const array STATIC_ALLOWED = [
        'index.php', '.htaccess', 'robots.txt', 'hot', 'favicon.ico', 'favicon-16x16.png', 'favicon-32x32.png',
        'favicon-48x48.png', 'apple-touch-icon.png', 'android-chrome-192x192.png', 'android-chrome-512x512.png',
        'safari-pinned-tab.svg', 'site.webmanifest', 'brand/logo.svg', 'brand/logo-inverse.svg',
    ];

    public function __construct(
        private readonly MediaStorage $storage,
        private readonly PublicCopies $copies,
        private readonly SlotDefaults $slotDefaults,
    ) {}

    /**
     * @return array{
     *     static_duplicates: list<string>,
     *     stale_copies: list<array{path: string, reason: string}>,
     *     public_leaks: list<array{path: string, reason: string}>,
     *     originals_off_private: list<array{asset_id: int, disk: string}>,
     *     noncanonical_originals: list<array{asset_id: int, object_key: string, expected: string}>,
     *     unassigned_slots: list<string>,
     *     duplicate_files: list<array{library: string, sha256: string, items: list<string>}>,
     *     fixed: list<string>
     * }
     */
    public function audit(?int $organizationId, bool $fix): array
    {
        $fixed = [];
        $orgIds = $organizationId !== null
            ? [$organizationId]
            : MediaLibrary::query()->distinct()->pluck('organization_id')->map(static fn ($v): int => (int) $v)->all();

        $stale = [];
        $leaks = [];
        $offPrivate = [];
        $noncanonical = [];
        $unassigned = [];
        $dupes = [];
        $staticDupes = [];

        foreach ($orgIds as $orgId) {
            [$s, $l] = $this->publicCopyChecks($orgId, $fix, $fixed);
            $stale = [...$stale, ...$s];
            $leaks = [...$leaks, ...$l];
            $offPrivate = [...$offPrivate, ...$this->offPrivate($orgId)];
            $noncanonical = [...$noncanonical, ...$this->canonical($orgId, $fix, $fixed)];
            $dupes = [...$dupes, ...$this->duplicates($orgId)];
            $staticDupes = [...$staticDupes, ...$this->staticDuplicates($orgId)];

            if (MediaLibrary::query()->where('organization_id', $orgId)->where('code', 'website')->exists()) {
                if ($fix) {
                    try {
                        $assigned = $this->slotDefaults->assign($orgId);
                    } catch (FilesystemException $error) {
                        report($error);
                        $assigned = [];
                    }
                    foreach ($assigned as $key) {
                        $fixed[] = "Assigned default slot {$key}.";
                    }
                }
                $unassigned = [...$unassigned, ...array_map(static fn (string $k): string => $orgId.':'.$k, $this->slotDefaults->unresolved($orgId))];
            }
        }

        return [
            'static_duplicates' => array_values(array_unique($staticDupes)),
            'stale_copies' => $stale,
            'public_leaks' => $leaks,
            'originals_off_private' => $offPrivate,
            'noncanonical_originals' => $noncanonical,
            'unassigned_slots' => $unassigned,
            'duplicate_files' => $dupes,
            'fixed' => $fixed,
        ];
    }

    /**
     * @param  list<string>  $fixed
     * @return array{0: list<array{path: string, reason: string}>, 1: list<array{path: string, reason: string}>}
     */
    private function publicCopyChecks(int $orgId, bool $fix, array &$fixed): array
    {
        $disk = Storage::disk(MediaStorage::PUBLIC_DISK);
        $stale = [];
        $leaks = [];

        $copies = MediaPublicCopy::query()->where('organization_id', $orgId)->get();
        $items = MediaItem::query()->whereIn('id', $copies->pluck('item_id')->unique()->all())->get()->keyBy('id');
        $libraries = MediaLibrary::query()->where('organization_id', $orgId)->get()->keyBy('id');

        foreach ($copies as $copy) {
            $item = $items->get($copy->item_id);
            $library = $libraries->get($copy->library_id);
            $reason = null;
            $leak = false;
            if (! $library instanceof MediaLibrary || ! $library->allowsPublicCopies()) {
                $reason = 'copy in a space that cannot be public';
                $leak = true;
            } elseif ($item === null || $item->library_id !== $copy->library_id) {
                $reason = 'item moved to another space';
                $leak = true;
            } elseif ($item->trashed_at !== null) {
                $reason = 'copy of a trashed item';
            } elseif ($item->current_version_id !== $copy->version_id) {
                $reason = 'copy of an older version';
            }

            if ($reason !== null) {
                if ($fix) {
                    try {
                        $this->copies->removeWhere([$copy]);
                        $fixed[] = "Removed public copy {$copy->public_path} ({$reason}).";

                        continue;
                    } catch (RuntimeException $error) {
                        report($error);
                    }
                }
                $entry = ['path' => $copy->public_path, 'reason' => $reason];
                $leak ? $leaks[] = $entry : $stale[] = $entry;

                continue;
            }

            if (! $disk->exists($copy->public_path)) {
                if ($fix) {
                    try {
                        $this->copies->publish($item);
                        if ($disk->fileExists($copy->public_path)) {
                            $fixed[] = "Re-published {$copy->public_path}.";
                        } else {
                            $stale[] = ['path' => $copy->public_path, 'reason' => 'file remains missing after re-publication'];
                        }
                    } catch (\Throwable) {
                        $stale[] = ['path' => $copy->public_path, 'reason' => 'file missing and cannot be re-published'];
                    }
                } else {
                    $stale[] = ['path' => $copy->public_path, 'reason' => 'file missing on the public disk'];
                }
            }
        }

        // Files in a restricted or client space directory, recorded or not, are leaks.
        $nonPublicCodes = $libraries->filter(static fn (MediaLibrary $l): bool => ! $l->allowsPublicCopies())->pluck('code')->all();
        foreach ($nonPublicCodes as $code) {
            $dir = 'media/'.$orgId.'/'.$code;
            if ($disk->exists($dir)) {
                foreach ($disk->allFiles($dir) as $file) {
                    if ($fix) {
                        try {
                            // The orphan pass can already have removed an untracked leak.
                            if (! $disk->exists($file) || ($disk->delete($file) && $disk->fileMissing($file))) {
                                $fixed[] = "Deleted public file {$file} from a private space.";

                                continue;
                            }
                        } catch (FilesystemException $error) {
                            report($error);
                        }
                    }
                    $leaks[] = ['path' => $file, 'reason' => 'public file in a private space'];
                }
            }
        }

        return [$stale, $leaks];
    }

    /** @return list<array{asset_id: int, disk: string}> */
    private function offPrivate(int $orgId): array
    {
        $rows = DB::table('assets')->where('organization_id', $orgId)->whereNotIn('disk', [MediaStorage::PRIVATE_DISK, 'private'])->get(['id', 'disk']);

        return array_values($rows->map(static fn (object $r): array => ['asset_id' => (int) $r->id, 'disk' => (string) $r->disk])->all());
    }

    /**
     * @param  list<string>  $fixed
     * @return list<array{asset_id: int, object_key: string, expected: string}>
     */
    private function canonical(int $orgId, bool $fix, array &$fixed): array
    {
        $rows = DB::table('assets as a')
            ->join('media_versions as v', 'v.asset_id', '=', 'a.id')
            ->join('media_items as i', 'i.id', '=', 'v.item_id')
            ->join('media_libraries as l', 'l.id', '=', 'i.library_id')
            ->where('a.organization_id', $orgId)
            ->get(['a.id', 'a.disk', 'a.object_key', 'a.original_name', 'a.ulid', 'v.revision', 'v.created_at', 'l.code']);

        $disk = Storage::disk(MediaStorage::PRIVATE_DISK);
        $bad = [];
        foreach ($rows as $row) {
            $space = preg_quote((string) $row->code, '#');
            if (preg_match('#^'.$orgId.'/'.$space.'/\d{4}/\d{2}/[0-9A-Za-z]{26}/v\d+/[^/]+$#', (string) $row->object_key) === 1) {
                continue;
            }
            $ulid = is_string($row->ulid) && $row->ulid !== '' ? $row->ulid : (string) Str::ulid();
            $created = $row->created_at !== null ? new \DateTimeImmutable((string) $row->created_at) : new \DateTimeImmutable;
            $expected = $this->storage->originalKey($orgId, (string) $row->code, $ulid, (int) $row->revision, (string) $row->original_name, $created->format('Y'), $created->format('m'));
            if ($fix && $disk->exists((string) $row->object_key) && ! $disk->exists($expected)) {
                try {
                    if ($disk->move((string) $row->object_key, $expected) && $disk->fileExists($expected)) {
                        DB::table('assets')->where('id', $row->id)->update(['disk' => MediaStorage::PRIVATE_DISK, 'object_key' => $expected, 'ulid' => $ulid]);
                        $fixed[] = "Moved original {$row->object_key} to {$expected}.";

                        continue;
                    }
                } catch (FilesystemException $error) {
                    report($error);
                }
            }
            $bad[] = ['asset_id' => (int) $row->id, 'object_key' => (string) $row->object_key, 'expected' => $expected];
        }

        return $bad;
    }

    /** @return list<array{library: string, sha256: string, items: list<string>}> */
    private function duplicates(int $orgId): array
    {
        $rows = DB::table('media_items as i')
            ->join('media_versions as v', 'v.id', '=', 'i.current_version_id')
            ->join('assets as a', 'a.id', '=', 'v.asset_id')
            ->join('media_libraries as l', 'l.id', '=', 'i.library_id')
            ->where('i.organization_id', $orgId)
            ->whereNull('i.trashed_at')
            ->whereNotNull('a.sha256')
            ->get(['l.code', 'a.sha256', 'i.title']);

        $out = [];
        foreach ($rows->groupBy(static fn (object $r): string => $r->code.'|'.$r->sha256) as $group) {
            if ($group->count() > 1) {
                $out[] = ['library' => (string) $group->first()->code, 'sha256' => (string) $group->first()->sha256, 'items' => array_values($group->pluck('title')->map(static fn ($t): string => (string) $t)->all())];
            }
        }

        return $out;
    }

    /** @return list<string> files in public/ whose bytes the library also holds */
    private function staticDuplicates(int $orgId): array
    {
        $known = DB::table('assets')->where('organization_id', $orgId)->whereNotNull('sha256')->pluck('sha256')->flip();
        if ($known->isEmpty()) {
            return [];
        }
        $root = public_path();
        $out = [];
        foreach (File::allFiles($root) as $file) {
            $relative = str_replace('\\', '/', $file->getRelativePathname());
            if (str_starts_with($relative, 'build/') || str_starts_with($relative, 'fonts/') || str_starts_with($relative, 'storage/') || in_array($relative, self::STATIC_ALLOWED, true)) {
                continue;
            }
            if ($known->has(hash_file('sha256', $file->getPathname()))) {
                $out[] = 'public/'.$relative;
            }
        }

        return $out;
    }
}
