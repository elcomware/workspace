<?php

namespace Modules\Media\Services;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Media\Actions\CreateFolder;
use Modules\Media\Actions\CreateMediaItem;
use Modules\Media\Classes\FolderName;
use Modules\Media\Jobs\GenerateMediaRenditions;
use Modules\Media\Models\Asset;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaPublicCopy;
use Throwable;

/** Stage only the fixed, hash-pinned repo marketing assets privately for editorial review. */
final class ReviewedLaunchMedia
{
    private const FOLDER = 'Launch review';

    private const SOURCES = [
        'service-concept-identity' => ['website', 'deploy/coming-soon/art/identity.webp', 'image/webp'],
        'service-concept-digital' => ['website', 'deploy/coming-soon/art/digital.webp', 'image/webp'],
        'service-concept-spaces' => ['website', 'deploy/coming-soon/art/spaces.webp', 'image/webp'],
        'social-card-en' => ['website', 'deploy/coming-soon/art/share-en.jpg', 'image/jpeg'],
        'social-card-fr' => ['website', 'deploy/coming-soon/art/share-fr.jpg', 'image/jpeg'],
        'brand-logo' => ['brand', 'docs/prototype-v11/prototype/public/brand/elcomware-dark.svg', 'image/svg+xml'],
        'favicon' => ['brand', 'docs/prototype-v11/prototype/public/brand/favicon.svg', 'image/svg+xml'],
        'hero-poster' => ['website', 'docs/prototype-v11/prototype/public/images/elcomware-film.webp', 'image/webp'],
    ];

    public function __construct(
        private readonly AccessControl $access,
        private readonly MediaStorage $storage,
        private readonly CreateFolder $folders,
        private readonly CreateMediaItem $items,
    ) {}

    /**
     * @param  array<string, mixed>  $manifest
     * @return array{ready:int,created:int,unchanged:int}
     */
    public function handle(Organization $org, Membership $actor, array $manifest, string $fingerprint, bool $apply): array
    {
        if ($org->slug !== 'elcomware-studio' || $actor->organization_id !== $org->id
            || ! $this->access->hasPermission($actor->user, $org, 'publishing.manage')) {
            throw new DomainException('An active, authorized Elcomware editor is required.');
        }
        $libraries = MediaLibrary::query()->where('organization_id', $org->id)->whereIn('code', ['brand', 'website'])->get()->keyBy('code');
        foreach (['brand', 'website'] as $code) {
            $library = $libraries->get($code);
            if (! $library instanceof MediaLibrary || ! $library->allowsPublicCopies()) {
                throw new DomainException('The existing brand and website media libraries must be ready.');
            }
            Gate::forUser($actor->user)->authorize('createFolder', $library);
        }

        $assets = [];
        $entries = $manifest['media'] ?? [];
        if (! is_array($entries) || count($entries) !== count(self::SOURCES)) {
            throw new DomainException('The exact reviewed asset inventory is required.');
        }
        foreach ($entries as $entry) {
            $role = $entry['role'] ?? '';
            $source = self::SOURCES[$role] ?? null;
            if ($source === null || isset($assets[$role]) || $source[1] !== ($entry['source'] ?? null)) {
                throw new DomainException('The exact reviewed asset inventory is required.');
            }
            $path = base_path($source[1]);
            if (! is_file($path) && str_starts_with($source[1], 'docs/')) {
                $path = base_path('deploy/production/content-review/release-assets/'.basename($source[1]));
            }
            $size = is_file($path) ? filesize($path) : false;
            if ($size === false || $size !== $entry['bytes'] || $size < 1 || $size > 2 * 1024 * 1024) {
                throw new DomainException('A reviewed asset is missing or has changed.');
            }
            // Read only one of the eight fixed, repository-owned assets, never a visitor-supplied path.
            $bytes = file_get_contents($path);
            if ($bytes === false || ! hash_equals((string) $entry['sha256'], hash('sha256', $bytes))
                || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $source[2]) {
                throw new DomainException('A reviewed asset hash or file type does not match.');
            }
            $assets[$role] = ['space' => $source[0], 'filename' => basename($source[1]), 'mime' => $source[2], 'bytes' => $bytes, 'sha' => $entry['sha256']];
        }

        $stats = ['ready' => 0, 'created' => 0, 'unchanged' => 0];
        $pending = [];
        // Verify every known conflict before creating the first item.
        foreach ($assets as $role => $asset) {
            $library = $libraries->get($asset['space']);
            $title = 'Launch review - '.$role;
            if ($this->existing($library, $title, $asset['sha'], $fingerprint)) {
                $stats['unchanged']++;
            } else {
                $stats['ready']++;
                $pending[$role] = $asset;
            }
        }
        if (! $apply) {
            return $stats;
        }
        $stats['ready'] = 0;
        foreach ($pending as $role => $asset) {
            $library = $libraries->get($asset['space']);
            $title = 'Launch review - '.$role;
            // One asset per transaction supports a safe exact retry after interruption.
            $key = null;
            try {
                $result = DB::transaction(function () use ($org, $actor, $library, $title, $role, $asset, $fingerprint, &$key): array {
                    $member = $this->access->lockGlobalPermission($org, $actor, 'publishing.manage');
                    $current = MediaLibrary::query()->where('organization_id', $org->id)->whereKey($library->id)->lockForUpdate()->firstOrFail();
                    if (! $current->allowsPublicCopies()) {
                        throw new DomainException('The review media library is no longer available.');
                    }
                    Gate::forUser($member->user)->authorize('createFolder', $current);
                    if ($this->existing($current, $title, $asset['sha'], $fingerprint)) {
                        return ['action' => 'unchanged', 'version' => null];
                    }
                    $folder = $current->folders()->whereNull('parent_id')->whereNull('trashed_at')->where('name', self::FOLDER)->first();
                    $folder ??= $this->folders->handle($member->user, $current, new FolderName(self::FOLDER), null);
                    $ulid = (string) Str::ulid();
                    $key = $this->storage->originalKey($org->id, $current->code, $ulid, 1, $asset['filename']);
                    if (! Storage::disk(MediaStorage::PRIVATE_DISK)->put($key, $asset['bytes'])) {
                        throw new DomainException('Private review storage could not write the asset.');
                    }
                    $record = Asset::create([
                        'organization_id' => $org->id, 'disk' => MediaStorage::PRIVATE_DISK,
                        'object_key' => $key, 'ulid' => $ulid, 'original_name' => $asset['filename'],
                        'media_type' => $asset['mime'], 'bytes' => strlen($asset['bytes']), 'sha256' => $asset['sha'],
                        'scan_status' => 'clean', 'uploaded_by' => $member->id,
                    ]);
                    $item = $this->items->handle($org, $folder, $member, $record, $title, 'image', 'Repository marketing asset for editorial review.', [
                        'source' => 'launch-review', 'manifest_sha256' => $fingerprint, 'role' => $role,
                    ]);

                    return ['action' => 'created', 'version' => $item->current_version_id];
                });
                $stats[$result['action']]++;
            } catch (Throwable $error) {
                // The only key eligible for cleanup is this operation’s newly allocated private key.
                if ($key !== null) {
                    Storage::disk(MediaStorage::PRIVATE_DISK)->delete($key);
                }
                throw $error;
            }
            if ($result['version'] !== null && in_array($asset['mime'], ['image/jpeg', 'image/webp'], true)) {
                GenerateMediaRenditions::dispatch($result['version']);
            }
        }

        return $stats;
    }

    private function existing(MediaLibrary $library, string $title, string $sha, string $fingerprint): bool
    {
        $item = MediaItem::query()->where('organization_id', $library->organization_id)->where('library_id', $library->id)
            ->whereNull('trashed_at')->whereRaw('lower(title) = ?', [mb_strtolower($title)])->with(['folder', 'currentVersion.asset'])->first();
        if ($item !== null) {
            $version = $item->currentVersion;
            $asset = $version?->asset;
            if ($item->folder->name !== self::FOLDER || $asset?->sha256 !== $sha
                || $asset->disk !== MediaStorage::PRIVATE_DISK
                || ($version->metadata['source'] ?? null) !== 'launch-review'
                || ($version->metadata['manifest_sha256'] ?? null) !== $fingerprint
                || MediaPublicCopy::query()->where('organization_id', $library->organization_id)->where('item_id', $item->id)->exists()
                || ! Storage::disk(MediaStorage::PRIVATE_DISK)->exists($asset->object_key)) {
                throw new DomainException('An existing media record needs editorial review; it was not changed.');
            }

            return true;
        }

        if ($this->storage->findDuplicateInSpace($library->organization_id, $library->id, $sha) !== null) {
            throw new DomainException('Matching bytes already exist in this library; reuse them through the editor.');
        }

        return false;
    }
}
