<?php

namespace Modules\Media\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Jobs\GenerateMediaRenditions;
use Modules\Media\Models\Asset;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaPublication;
use Modules\Media\Models\MediaRendition;
use Modules\Media\Models\MediaVersion;

/**
 * Audits storage health, per-space usage, orphans, missing files, missing
 * renditions, broken public links, folder path integrity, and public/storage symlink.
 */
final class MediaDoctorService
{
    public function __construct(private readonly MediaStorage $storage, private readonly PlacementAudit $placement) {}

    /**
     * @return array{
     *     symlink_ok: bool,
     *     spaces: list<array<string, mixed>>,
     *     totals: array{private_bytes: int, public_bytes: int, items: int, issues: int},
     *     missing_files: list<array{asset_id: int, object_key: string, disk: string}>,
     *     orphan_files: list<array{disk: string, path: string, bytes: int}>,
     *     missing_renditions: list<array{version_id: int, item_id: int}>,
     *     broken_public_links: list<array{publication_id: int, public_path: string}>,
     *     bad_folder_paths: list<array{folder_id: int, current: string, expected: string}>,
     *     placement: array{static_duplicates: list<string>, stale_copies: list<array{path: string, reason: string}>, public_leaks: list<array{path: string, reason: string}>, originals_off_private: list<array{asset_id: int, disk: string}>, noncanonical_originals: list<array{asset_id: int, object_key: string, expected: string}>, unassigned_slots: list<string>, duplicate_files: list<array{library: string, sha256: string, items: list<string>}>, fixed: list<string>},
     *     fixed: list<string>
     * }
     */
    public function diagnose(?int $organizationId = null, bool $fix = false): array
    {
        $fixed = [];
        $symlinkPath = public_path('storage');
        $symlinkOk = is_link($symlinkPath) && is_dir($symlinkPath);
        if (! $symlinkOk && $fix) {
            Artisan::call('storage:link');
            $symlinkOk = is_link($symlinkPath) && is_dir($symlinkPath);
            if ($symlinkOk) {
                $fixed[] = 'Created public/storage symlink.';
            }
        }

        // 1. Folder materialised path check.
        $badPaths = [];
        $folderQuery = MediaFolder::query()->orderBy('id');
        if ($organizationId !== null) {
            $folderQuery->where('organization_id', $organizationId);
        }
        $allFolders = $folderQuery->get();
        $parentMap = [];
        foreach ($allFolders as $f) {
            $parentMap[$f->id] = $f->parent_id;
        }
        foreach ($allFolders as $f) {
            $chain = [$f->id];
            $cursor = $f->parent_id;
            $guard = 0;
            while ($cursor !== null && $guard++ < 32) {
                if (in_array($cursor, $chain, true)) {
                    break;
                }
                array_unshift($chain, $cursor);
                $cursor = $parentMap[$cursor] ?? null;
            }
            $expected = '/'.implode('/', $chain).'/';
            $expectedDepth = max(0, count($chain) - 1);
            if ($f->path !== $expected || $f->depth !== $expectedDepth) {
                if ($fix) {
                    $f->forceFill(['path' => $expected, 'depth' => $expectedDepth])->save();
                    $fixed[] = "Rebuilt path for folder #{$f->id} -> {$expected}";
                } else {
                    $badPaths[] = ['folder_id' => $f->id, 'current' => (string) $f->path, 'expected' => $expected];
                }
            }
        }

        // 2. Missing files referenced by assets table.
        $missingFiles = [];
        $assetQuery = Asset::query()->orderBy('id');
        if ($organizationId !== null) {
            $assetQuery->where('organization_id', $organizationId);
        }
        $assets = $assetQuery->get();
        $knownPrivateKeys = [];
        foreach ($assets as $asset) {
            $diskName = $this->storage->normalizeDisk($asset->disk);
            if ($diskName === MediaStorage::PRIVATE_DISK) {
                $knownPrivateKeys[$asset->object_key] = true;
            }
            if (! Storage::disk($diskName)->exists($asset->object_key)) {
                $missingFiles[] = [
                    'asset_id' => $asset->id,
                    'object_key' => $asset->object_key,
                    'disk' => $diskName,
                ];
            }
        }

        // 3. Missing raster image renditions (160/320/640 webp).
        $missingRenditions = [];
        $versionQuery = MediaVersion::query()
            ->with(['asset', 'item'])
            ->whereHas('asset', static fn ($q) => $q->whereIn('media_type', ['image/jpeg', 'image/png', 'image/webp', 'image/gif']))
            ->whereHas('item', static fn ($q) => $q->whereNull('trashed_at'));
        if ($organizationId !== null) {
            $versionQuery->where('organization_id', $organizationId);
        }
        $versions = $versionQuery->get();
        $existingRenditions = DB::table('media_renditions')
            ->whereIn('version_id', $versions->pluck('id')->all() ?: [-1])
            ->where('job_status', 'ready')
            ->get(['version_id', 'preset'])
            ->groupBy('version_id');

        $expectedPresets = array_keys(GenerateMediaRenditions::PRESETS);
        foreach ($versions as $version) {
            $have = $existingRenditions->get($version->id)?->pluck('preset')->all() ?? [];
            $missing = array_diff($expectedPresets, $have);
            // GenerateMediaRenditions uses the original at this size for smaller images.
            if ($version->width_px !== null && $version->width_px <= 1024) {
                $missing = array_diff($missing, ['web_1024']);
            }
            if ($missing !== []) {
                if ($fix && $version->asset !== null && Storage::disk($this->storage->normalizeDisk($version->asset->disk))->exists($version->asset->object_key)) {
                    GenerateMediaRenditions::dispatchSync($version->id);
                    $fixed[] = "Generated missing renditions for version #{$version->id}.";
                } else {
                    $missingRenditions[] = ['version_id' => $version->id, 'item_id' => $version->item_id];
                }
            }
        }

        // Re-collect known private keys after any rendition fixes.
        if ($fix) {
            $knownPrivateKeys = [];
            $allPrivate = Asset::query()->get(['disk', 'object_key']);
            foreach ($allPrivate as $a) {
                if ($this->storage->normalizeDisk($a->disk) === MediaStorage::PRIVATE_DISK) {
                    $knownPrivateKeys[$a->object_key] = true;
                }
            }
        }

        // 4. Broken public links.
        $brokenLinks = [];
        $pubQuery = MediaPublication::query()->whereNull('withdrawn_at');
        if ($organizationId !== null) {
            $pubQuery->where('organization_id', $organizationId);
        }
        $publications = $pubQuery->get();
        $copyQuery = DB::table('media_public_copies');
        if ($organizationId !== null) {
            $copyQuery->where('organization_id', $organizationId);
        }
        $knownPublicKeys = array_fill_keys($copyQuery->pluck('public_path')->all(), true);
        $publicDisk = Storage::disk(MediaStorage::PUBLIC_DISK);
        $privateDisk = Storage::disk(MediaStorage::PRIVATE_DISK);

        foreach ($publications as $pub) {
            $knownPublicKeys[$pub->public_path] = true;
            if (! $publicDisk->exists($pub->public_path)) {
                $repaired = false;
                if ($fix) {
                    $rendition = MediaRendition::query()->with('asset')->find($pub->rendition_id);
                    if ($rendition?->asset !== null && $privateDisk->exists($rendition->asset->object_key)) {
                        $publicDisk->put($pub->public_path, (string) $privateDisk->get($rendition->asset->object_key));
                        $fixed[] = "Repaired public link {$pub->public_path}.";
                        $repaired = true;
                    }
                }
                if (! $repaired) {
                    $brokenLinks[] = ['publication_id' => $pub->id, 'public_path' => $pub->public_path];
                }
            }
        }

        // 5. Orphan files on private and public disks (only numeric org folders).
        $orphanFiles = [];
        $orgScope = $organizationId !== null ? [(string) $organizationId] : null;
        foreach ($privateDisk->directories() as $dir) {
            if (! ctype_digit(basename($dir))) {
                continue;
            }
            if ($orgScope !== null && ! in_array(basename($dir), $orgScope, true)) {
                continue;
            }
            foreach ($privateDisk->allFiles($dir) as $file) {
                if (! isset($knownPrivateKeys[$file])) {
                    if ($fix) {
                        $privateDisk->delete($file);
                        $fixed[] = "Deleted orphan private file {$file}.";
                    } else {
                        $orphanFiles[] = [
                            'disk' => MediaStorage::PRIVATE_DISK,
                            'path' => $file,
                            'bytes' => (int) $privateDisk->size($file),
                        ];
                    }
                }
            }
        }

        if ($publicDisk->exists('media')) {
            foreach ($publicDisk->allFiles('media') as $file) {
                $parts = explode('/', $file);
                $orgDir = $parts[1] ?? '';
                if ($orgScope !== null && ! in_array($orgDir, $orgScope, true)) {
                    continue;
                }
                if (! isset($knownPublicKeys[$file])) {
                    if ($fix) {
                        $publicDisk->delete($file);
                        $fixed[] = "Deleted orphan public file {$file}.";
                    } else {
                        $orphanFiles[] = [
                            'disk' => MediaStorage::PUBLIC_DISK,
                            'path' => $file,
                            'bytes' => (int) $publicDisk->size($file),
                        ];
                    }
                }
            }
        }

        // 6. Per-space usage summary.
        $libQuery = MediaLibrary::query()->orderBy('organization_id')->orderBy('code');
        if ($organizationId !== null) {
            $libQuery->where('organization_id', $organizationId);
        }
        $libraries = $libQuery->get();
        $spaces = [];
        $totalItems = 0;
        $privateBytes = 0;
        $publicBytes = 0;

        foreach ($libraries as $lib) {
            $itemCount = (int) DB::table('media_items')
                ->where('library_id', $lib->id)
                ->whereNull('trashed_at')
                ->count();

            $bytes = (int) DB::table('media_items as mi')
                ->join('media_versions as mv', 'mv.id', '=', 'mi.current_version_id')
                ->join('assets as a', 'a.id', '=', 'mv.asset_id')
                ->where('mi.library_id', $lib->id)
                ->whereNull('mi.trashed_at')
                ->sum('a.bytes');

            $renditionBytes = (int) DB::table('media_items as mi')
                ->join('media_versions as mv', 'mv.item_id', '=', 'mi.id')
                ->join('media_renditions as mr', 'mr.version_id', '=', 'mv.id')
                ->join('assets as a', 'a.id', '=', 'mr.asset_id')
                ->where('mi.library_id', $lib->id)
                ->whereNull('mi.trashed_at')
                ->sum('a.bytes');

            $pubCount = (int) DB::table('media_public_copies as pc')
                ->join('media_items as mi', 'mi.id', '=', 'pc.item_id')
                ->where('pc.library_id', $lib->id)
                ->where('pc.preset', 'original')
                ->whereNull('mi.trashed_at')
                ->count();
            $publicCopyBytes = (int) DB::table('media_public_copies')->where('library_id', $lib->id)->sum('bytes');

            $totalItems += $itemCount;
            $privateBytes += $bytes + $renditionBytes;
            $publicBytes += $publicCopyBytes;

            $spaces[] = [
                'id' => $lib->id,
                'key' => $lib->code,
                'title' => $lib->title,
                'module' => (string) ($lib->module ?? 'core'),
                'classification' => $lib->classification,
                'visibility' => (string) ($lib->visibility ?? 'private'),
                'restricted_root' => (bool) ($lib->restricted_root ?? false),
                'items' => $itemCount,
                'bytes' => $bytes,
                'rendition_bytes' => $renditionBytes,
                'published_copies' => $pubCount,
                'quota_bytes' => (int) ($lib->quota_bytes ?? 5_368_709_120),
            ];
        }

        $placement = $this->placement->audit($organizationId, $fix);
        $fixed = [...$fixed, ...$placement['fixed']];

        $issueCount = ($symlinkOk ? 0 : 1)
            + count($placement['static_duplicates'])
            + count($placement['stale_copies'])
            + count($placement['public_leaks'])
            + count($placement['originals_off_private'])
            + count($placement['noncanonical_originals'])
            + count($placement['unassigned_slots'])
            + count($placement['duplicate_files'])
            + count($missingFiles)
            + count($orphanFiles)
            + count($missingRenditions)
            + count($brokenLinks)
            + count($badPaths);

        return [
            'symlink_ok' => $symlinkOk,
            'spaces' => $spaces,
            'totals' => [
                'private_bytes' => $privateBytes,
                'public_bytes' => $publicBytes,
                'items' => $totalItems,
                'issues' => $issueCount,
            ],
            'missing_files' => $missingFiles,
            'orphan_files' => $orphanFiles,
            'missing_renditions' => $missingRenditions,
            'broken_public_links' => $brokenLinks,
            'bad_folder_paths' => $badPaths,
            'placement' => $placement,
            'fixed' => $fixed,
        ];
    }
}
