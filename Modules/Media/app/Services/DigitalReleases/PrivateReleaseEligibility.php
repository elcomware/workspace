<?php

namespace Modules\Media\Services\DigitalReleases;

use ErrorException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use Modules\Media\Models\Asset;
use Modules\Media\Models\MediaDigitalRelease;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaRight;
use Modules\Media\Models\MediaScan;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Services\MediaStorage;

final class PrivateReleaseEligibility
{
    public const string SPACE = 'commerce-releases';

    public function inspect(int $org, int $versionId, int $rightId): ?PrivateReleaseFacts
    {
        return $this->inspectInternal($org, $versionId, $rightId, checkObjectAvailability: true);
    }

    /** Database/fingerprint authorization only, suitable for a short database transaction. */
    public function inspectDatabaseMetadata(int $org, int $versionId, int $rightId): ?PrivateReleaseFacts
    {
        return $this->inspectInternal($org, $versionId, $rightId, checkObjectAvailability: false);
    }

    private function inspectInternal(int $org, int $versionId, int $rightId, bool $checkObjectAvailability): ?PrivateReleaseFacts
    {
        $version = MediaVersion::query()->where('organization_id', $org)->with(['asset', 'item.library', 'item.folder'])->find($versionId);
        if (! $version instanceof MediaVersion || ! $this->privateVersion($org, $version, $checkObjectAvailability)) {
            return null;
        }
        $asset = $version->asset;
        $right = MediaRight::query()->where('organization_id', $org)->where('version_id', $versionId)->find($rightId);
        if (! $right instanceof MediaRight || $right->revoked_at !== null || $right->starts->gt(today()) || ($right->ends !== null && $right->ends->lt(today())) || trim($right->rights_holder) === '' || trim($right->license) === '' || trim($right->permitted_use) === '' || $right->evidence_id === null || $right->evidence_id === $asset->id) {
            return null;
        }
        // Consent records, if present, must all remain current. The explicit reviewer
        // determines whether consent is required; absence alone is never proof of consent.
        if (DB::table('media_consents')->where('organization_id', $org)->where('version_id', $versionId)->where(fn ($q) => $q->whereNotNull('withdrawn_at')->orWhere('expires_at', '<=', now())->orWhere('obtained_at', '>', now()))->exists()) {
            return null;
        }
        $evidenceVersion = MediaVersion::query()->where('organization_id', $org)->where('asset_id', $right->evidence_id)->with(['asset', 'item.library', 'item.folder'])->first();
        if (! $evidenceVersion instanceof MediaVersion || ! $this->privateVersion($org, $evidenceVersion, $checkObjectAvailability)) {
            return null;
        }
        $evidence = $evidenceVersion->asset;
        $scan = $this->latestCleanScan($org, $asset);
        if ($scan === null || $this->latestCleanScan($org, $evidence) === null) {
            return null;
        }

        return new PrivateReleaseFacts($version, $asset, $right, $evidenceVersion, $evidence, $scan,
            self::fingerprint([$version->id, $version->item_id, $version->revision, self::assetFingerprint($asset)]),
            self::fingerprint([$right->id, $right->version_id, $right->rights_holder, $right->license, $right->permitted_use, $right->public_use, $right->starts->toDateString(), $right->ends?->toDateString(), self::assetFingerprint($evidence)]),
            self::scanFingerprint($scan),
        );
    }

    public function matches(MediaDigitalRelease $release, PrivateReleaseFacts $facts): bool
    {
        $scan = MediaScan::query()->where('organization_id', $release->organization_id)->where('asset_id', $facts->asset->id)->find($release->scan_id);

        return $release->withdrawn_at === null && $release->item_id === $facts->version->item_id
            && $release->version_id === $facts->version->id && $release->rights_id === $facts->right->id && $release->evidence_version_id === $facts->evidenceVersion->id
            && hash_equals($release->content_fingerprint, $facts->contentFingerprint) && hash_equals($release->rights_fingerprint, $facts->rightsFingerprint)
            && $scan instanceof MediaScan && $scan->result === 'clean' && hash_equals($release->scan_fingerprint, self::scanFingerprint($scan));
    }

    /** Full byte verification is preparation work, not a per-page render or authorization to download. */
    public function verifiesBytes(Asset $asset): bool
    {
        return $this->readVerified($asset, $asset->bytes, null);
    }

    /** @return resource|null Verified same bytes, rewound and owned by the caller. */
    public function prepareVerifiedBytes(Asset $asset, int $maxBytes)
    {
        if ($asset->bytes < 1 || $asset->bytes > $maxBytes) {
            return null;
        }
        // A full temporary volume must deny preparation, not log a private filesystem path.
        $spool = @tmpfile();
        if ($spool === false) {
            return null;
        }
        $prepared = false;
        try {
            $prepared = $this->readVerified($asset, $maxBytes, $spool) && rewind($spool);

            return $prepared ? $spool : null;
        } catch (ErrorException) {
            return null;
        } finally {
            if (! $prepared) {
                fclose($spool);
            }
        }
    }

    /** @param resource|null $spool */
    private function readVerified(Asset $asset, int $maxBytes, $spool): bool
    {
        if ($asset->bytes < 1 || $asset->bytes > $maxBytes) {
            return false;
        }
        try {
            $stream = Storage::disk(MediaStorage::PRIVATE_DISK)->readStream($asset->object_key);
            if (! is_resource($stream)) {
                return false;
            }
            try {
                $context = hash_init('sha256');
                $bytes = 0;
                while (! feof($stream)) {
                    $chunk = fread($stream, 65536);
                    if ($chunk === false || ($chunk === '' && ! feof($stream))) {
                        return false;
                    }
                    $bytes += strlen($chunk);
                    if ($bytes > $asset->bytes || $bytes > $maxBytes || ($spool !== null && fwrite($spool, $chunk) !== strlen($chunk))) {
                        return false;
                    }
                    hash_update($context, $chunk);
                }

                return $bytes === $asset->bytes && hash_equals($asset->sha256, hash_final($context));
            } finally {
                fclose($stream);
            }
        } catch (FilesystemException|ErrorException) {
            return false;
        }
    }

    private function privateVersion(int $org, MediaVersion $version, bool $checkObjectAvailability): bool
    {
        $item = $version->item;
        $asset = $version->asset;
        if (! $item instanceof MediaItem || ! $asset instanceof Asset || $item->organization_id !== $org || $asset->organization_id !== $org || $item->status !== 'ready' || $item->trashed_at !== null || $asset->scan_status !== 'clean' || $asset->bytes <= 0 || preg_match('/\A[0-9a-f]{64}\z/', $asset->sha256) !== 1 || ! in_array($asset->disk, ['local', 'private'], true)) {
            return false;
        }
        $library = $item->library;
        $folder = $item->folder;
        if (! $library instanceof MediaLibrary || $library->organization_id !== $org || $library->code !== self::SPACE || $library->module !== 'catalogue' || $library->visibility !== 'private' || $library->classification !== 'internal' || $library->scope_type !== null || $library->scope_id !== null || $library->archived_at !== null || $library->team_icon !== null || $library->restricted_root || ! $folder instanceof MediaFolder || $folder->organization_id !== $org || $folder->library_id !== $library->id || $folder->trashed_at !== null) {
            return false;
        }
        $path = $asset->object_key;
        if (preg_match('~\A'.$org.'/'.self::SPACE.'/[0-9]{4}/[0-9]{2}/[0-9A-Za-z]{26}/v[1-9][0-9]*/[a-zA-Z0-9_.-]+\z~', $path) !== 1 || in_array(basename($path), ['.', '..'], true)) {
            return false;
        }
        if (preg_match('~\A/(?:[1-9][0-9]*/)+\z~', $folder->path) !== 1) {
            return false;
        }
        $ancestors = explode('/', trim($folder->path, '/'));
        if (count($ancestors) !== $folder->depth + 1 || end($ancestors) !== (string) $folder->id || count(array_unique($ancestors)) !== count($ancestors) || DB::table('media_folders')->where('organization_id', $org)->where('library_id', $library->id)->whereIn('id', $ancestors)->whereNull('trashed_at')->count() !== count($ancestors)) {
            return false;
        }
        if (DB::table('media_public_copies')->where('organization_id', $org)->where('version_id', $version->id)->exists()
            || DB::table('media_publications')->where('organization_id', $org)->where('version_id', $version->id)->whereNull('withdrawn_at')->exists()
            || DB::table('media_shares')->where('organization_id', $org)->where('version_id', $version->id)->whereNull('revoked_at')->where('expires_at', '>', now())->exists()
            || DB::table('media_holds')->where('organization_id', $org)->where('item_id', $item->id)->whereNull('released_at')->exists()) {
            return false;
        }
        if (! $checkObjectAvailability) {
            return true;
        }
        try {
            $disk = Storage::disk(MediaStorage::PRIVATE_DISK);

            return $disk->exists($path) && $disk->size($path) === $asset->bytes;
        } catch (FilesystemException) {
            return false;
        }
    }

    private function latestCleanScan(int $org, Asset $asset): ?MediaScan
    {
        $scan = MediaScan::query()->where('organization_id', $org)->where('asset_id', $asset->id)->orderByDesc('scanned_at')->orderByDesc('id')->first();

        return $scan instanceof MediaScan && $scan->result === 'clean' && trim($scan->engine) !== '' && trim($scan->signature_version) !== '' && $scan->scanned_at->gte($asset->created_at) && $scan->scanned_at->lte(now()) ? $scan : null;
    }

    private static function assetFingerprint(Asset $asset): string
    {
        return self::fingerprint([$asset->id, $asset->organization_id, $asset->disk, $asset->object_key, $asset->sha256, $asset->bytes, $asset->media_type]);
    }

    private static function scanFingerprint(MediaScan $scan): string
    {
        return self::fingerprint([$scan->id, $scan->asset_id, $scan->engine, $scan->signature_version, $scan->result, $scan->scanned_at->toISOString()]);
    }

    /** @param list<mixed> $values */
    private static function fingerprint(array $values): string
    {
        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }
}
