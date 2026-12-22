<?php

namespace Modules\Media\Services;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\UnableToWriteFile;
use Modules\Media\Actions\CreateMediaItem;
use Modules\Media\Jobs\GenerateMediaRenditions;
use Modules\Media\Models\Asset;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaVersion;

/**
 * Idempotent filing of files into a space: folders by path, items by title,
 * a new version when the bytes of an existing item changed, no second item
 * for identical bytes (SHA-256 within a space). Running it twice adds nothing.
 */
final class LibraryIngest
{
    private const array MIME = [
        'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
        'webp' => 'image/webp', 'gif' => 'image/gif', 'ico' => 'image/x-icon',
        'mp4' => 'video/mp4', 'webm' => 'video/webm',
        'pdf' => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'html' => 'text/html', 'css' => 'text/css', 'json' => 'application/json', 'js' => 'text/javascript',
        'txt' => 'text/plain', 'webmanifest' => 'application/manifest+json',
    ];

    public function __construct(
        private readonly MediaStorage $storage,
        private readonly CreateMediaItem $create,
    ) {}

    public function mimeFor(string $filename): string
    {
        return self::MIME[strtolower((string) pathinfo($filename, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    }

    public function kindFor(string $mime): string
    {
        return str_starts_with($mime, 'image/') ? 'image' : (str_starts_with($mime, 'video/') ? 'video' : 'document');
    }

    /** Finds or creates a nested folder ("Logos/Colour"). */
    public function folder(MediaLibrary $library, string $path, int $memberId): MediaFolder
    {
        $parent = null;
        foreach (array_filter(array_map('trim', explode('/', $path)), static fn (string $p): bool => $p !== '') as $name) {
            $existing = MediaFolder::query()
                ->where('library_id', $library->id)
                ->where('parent_id', $parent?->id)
                ->whereNull('trashed_at')
                ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
                ->first();
            if (! $existing instanceof MediaFolder) {
                $position = (int) (MediaFolder::query()->where('library_id', $library->id)->where('parent_id', $parent?->id)->max('position') ?? -1) + 1;
                $existing = new MediaFolder;
                $existing->forceFill([
                    'organization_id' => $library->organization_id,
                    'library_id' => $library->id,
                    'parent_id' => $parent?->id,
                    'name' => $name,
                    'position' => $position,
                    'inherit_access' => $parent !== null ? $parent->inherit_access : ! $library->restricted_root,
                    'created_by' => $memberId,
                    'path' => '/',
                    'depth' => $parent !== null ? $parent->depth + 1 : 0,
                ])->save();
                $existing->forceFill(['path' => ($parent->path ?? '/').$existing->id.'/'])->save();
            }
            $parent = $existing;
        }
        if (! $parent instanceof MediaFolder) {
            throw new \InvalidArgumentException('Folder path is empty.');
        }

        return $parent;
    }

    /**
     * @return array{item: MediaItem, action: 'created'|'versioned'|'moved'|'unchanged'|'duplicate'}
     */
    public function file(Organization $org, MediaLibrary $library, string $folderPath, Membership $actor, string $title, string $filename, string $bytes, ?string $note = null): array
    {
        $folder = $this->folder($library, $folderPath, $actor->id);
        $sha = hash('sha256', $bytes);
        $mime = $this->mimeFor($filename);

        $existing = MediaItem::query()
            ->where('library_id', $library->id)
            ->whereNull('trashed_at')
            ->whereRaw('lower(title) = ?', [mb_strtolower($title)])
            ->first();

        if ($existing instanceof MediaItem) {
            $action = 'unchanged';
            $current = MediaVersion::query()->with('asset')->find($existing->current_version_id);
            if ($current?->asset?->sha256 !== $sha) {
                $this->addVersion($org, $library, $existing, $actor, $filename, $mime, $bytes, $sha, $note);
                $action = 'versioned';
            }
            if ($existing->folder_id !== $folder->id) {
                $existing->forceFill(['folder_id' => $folder->id])->save();
                $action = $action === 'unchanged' ? 'moved' : $action;
            }

            return ['item' => $existing->refresh(), 'action' => $action];
        }

        $duplicate = $this->storage->findDuplicateInSpace($org->id, $library->id, $sha);
        if ($duplicate !== null) {
            $dup = MediaItem::query()->find($duplicate['item_id']);
            if ($dup instanceof MediaItem) {
                return ['item' => $dup, 'action' => 'duplicate'];
            }
        }

        $asset = $this->store($org, $library, $actor, $filename, $mime, $bytes, $sha, 1);
        $item = $this->create->handle($org, $folder, $actor, $asset, $title, $this->kindFor($mime), $note, ['seeded' => true]);
        $this->renditions($item, $mime);

        return ['item' => $item, 'action' => 'created'];
    }

    private function addVersion(Organization $org, MediaLibrary $library, MediaItem $item, Membership $actor, string $filename, string $mime, string $bytes, string $sha, ?string $note): void
    {
        $revision = (int) MediaVersion::query()->where('item_id', $item->id)->max('revision') + 1;
        $asset = $this->store($org, $library, $actor, $filename, $mime, $bytes, $sha, $revision);
        $version = MediaVersion::create([
            'organization_id' => $org->id,
            'item_id' => $item->id,
            'asset_id' => $asset->id,
            'revision' => $revision,
            'change_note' => $note ?? 'Replaced with the official brand asset.',
            'metadata' => ['seeded' => true],
            'created_by' => $actor->id,
        ]);
        $item->forceFill(['current_version_id' => $version->id, 'status' => 'ready', 'kind' => $this->kindFor($mime)])->save();
        $this->renditions($item, $mime);
    }

    private function store(Organization $org, MediaLibrary $library, Membership $actor, string $filename, string $mime, string $bytes, string $sha, int $revision): Asset
    {
        $ulid = (string) Str::ulid();
        $key = $this->storage->originalKey($org->id, $library->code, $ulid, $revision, $filename);
        $disk = Storage::disk(MediaStorage::PRIVATE_DISK);
        try {
            if (! $disk->put($key, $bytes)) {
                throw UnableToWriteFile::atLocation($key, 'Private media storage rejected the write');
            }
        } catch (UnableToWriteFile $error) {
            // This is a fresh, private ULID key, never a prior version's file.
            try {
                if (! $disk->delete($key)) {
                    report(new \RuntimeException('Could not clean up an incomplete private media file: '.$key));
                }
            } catch (\Throwable $cleanupError) {
                report($cleanupError);
            }
            throw $error;
        }

        return Asset::create([
            'organization_id' => $org->id,
            'disk' => MediaStorage::PRIVATE_DISK,
            'object_key' => $key,
            'ulid' => $ulid,
            'original_name' => mb_substr($filename, 0, 255),
            'media_type' => $mime,
            'bytes' => strlen($bytes),
            'sha256' => $sha,
            'scan_status' => 'clean',
            'uploaded_by' => $actor->id,
        ]);
    }

    private function renditions(MediaItem $item, string $mime): void
    {
        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true) && $item->current_version_id !== null) {
            GenerateMediaRenditions::dispatchSync((int) $item->current_version_id);
        }
    }
}
