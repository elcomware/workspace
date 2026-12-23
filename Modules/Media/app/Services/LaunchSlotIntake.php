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
use Modules\Media\Models\MediaSlotAssignment;
use Throwable;

/** First-launch candidate intake only. It cannot publish or assign a slot. */
final class LaunchSlotIntake
{
    private const FOLDER = 'Launch slot review';

    private const PRIOR_MANIFEST = '2770f54d6f56df70958b8dbce37d918e78ce81bc5c23d525ba44a85a1566257c';

    private const MIME = [
        'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp',
        'mp4' => 'video/mp4', 'webm' => 'video/webm',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'pdf' => 'application/pdf',
    ];

    public function __construct(
        private readonly AccessControl $access,
        private readonly MediaStorage $storage,
        private readonly CreateFolder $folders,
        private readonly CreateMediaItem $items,
        private readonly LaunchSlotInventory $inventory,
    ) {}

    /** @return array{ready:int,created:int,unchanged:int,reused:int} */
    public function handle(Organization $org, Membership $actor, string $fingerprint, bool $apply): array
    {
        if ($org->slug !== 'elcomware-studio' || $actor->organization_id !== $org->id
            || ! $actor->user->hasVerifiedEmail()
            || ! $this->access->hasPermission($actor->user, $org, 'publishing.manage')) {
            throw new DomainException('An explicit verified Elcomware editor is required.');
        }
        $raw = file_get_contents(base_path('deploy/production/content-review/slot-inventory.json'));
        if ($raw === false || ! hash_equals($fingerprint, hash('sha256', $raw))) {
            throw new DomainException('The exact slot inventory SHA256 is required.');
        }
        $manifest = json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
        try {
            $actual = $this->inventory->build(base_path());
        } catch (\RuntimeException $exception) {
            throw new DomainException('The slot source inventory could not be verified.', previous: $exception);
        }
        if ($manifest['schema'] !== 1 || $manifest['status'] !== 'pending-owner-review'
            || $manifest['target'] !== 'elcomware-studio' || $manifest['slots'] !== $actual) {
            throw new DomainException('The slot inventory differs from the fixed review candidates.');
        }
        $libraries = MediaLibrary::query()->where('organization_id', $org->id)->whereIn('code', ['brand', 'website'])->get()->keyBy('code');
        foreach (['brand', 'website'] as $space) {
            $library = $libraries->get($space);
            if (! $library instanceof MediaLibrary || ! $library->allowsPublicCopies()) {
                throw new DomainException('Prepare the brand and website libraries first.');
            }
            Gate::forUser($actor->user)->authorize('createFolder', $library);
        }
        $stats = ['ready' => 0, 'created' => 0, 'unchanged' => 0, 'reused' => 0];
        $pending = [];
        // Verify all bounded source files and known conflicts before the first write.
        foreach ($actual as $row) {
            $filename = basename($row['path']);
            $space = str_starts_with($row['path'], LaunchSlotInventory::ROOT.'brand/') ? 'brand' : 'website';
            $mime = self::MIME[strtolower(pathinfo($filename, PATHINFO_EXTENSION))] ?? null;
            if ($mime === null || $row['bytes'] > 4 * 1024 * 1024) {
                throw new DomainException('A slot candidate has an unsupported file type or size.');
            }
            $bytes = file_get_contents(base_path($row['path']));
            if ($bytes === false || strlen($bytes) !== $row['bytes'] || ! hash_equals($row['sha256'], hash('sha256', $bytes))
                || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $mime) {
                throw new DomainException('A slot candidate has changed.');
            }
            $library = $libraries->get($space);
            $status = $this->existing($library, $row['slot'], $row['sha256'], $fingerprint);
            $stats[$status]++;
            if ($status === 'ready') {
                $pending[] = [$library, $row, $filename, $mime, $bytes];
            }
        }

        if (! $apply) {
            return $stats;
        }

        $stats['ready'] = 0;
        foreach ($pending as [$library, $row, $filename, $mime, $bytes]) {
            $key = null;
            try {
                $result = DB::transaction(function () use ($org, $actor, $library, $row, $filename, $mime, $bytes, $fingerprint, &$key): array {
                    $member = $this->access->lockGlobalPermission($org, $actor, 'publishing.manage');
                    $current = MediaLibrary::query()->where('organization_id', $org->id)->whereKey($library->id)->lockForUpdate()->firstOrFail();
                    if (! $current->allowsPublicCopies()) {
                        throw new DomainException('The review media library is no longer available.');
                    }
                    Gate::forUser($member->user)->authorize('createFolder', $current);
                    $status = $this->existing($current, $row['slot'], $row['sha256'], $fingerprint);
                    if ($status !== 'ready') {
                        return ['status' => $status, 'version' => null];
                    }
                    $folder = $current->folders()->whereNull('parent_id')->whereNull('trashed_at')->where('name', self::FOLDER)->first();
                    $folder ??= $this->folders->handle($member->user, $current, new FolderName(self::FOLDER), null);
                    $ulid = (string) Str::ulid();
                    $key = $this->storage->originalKey($org->id, $current->code, $ulid, 1, $filename);
                    if (! Storage::disk(MediaStorage::PRIVATE_DISK)->put($key, $bytes)) {
                        throw new DomainException('Private slot review storage could not write the asset.');
                    }
                    $record = Asset::create([
                        'organization_id' => $org->id, 'disk' => MediaStorage::PRIVATE_DISK,
                        'object_key' => $key, 'ulid' => $ulid, 'original_name' => $filename,
                        'media_type' => $mime, 'bytes' => strlen($bytes), 'sha256' => $row['sha256'],
                        'scan_status' => 'clean', 'uploaded_by' => $member->id,
                    ]);
                    $item = $this->items->handle($org, $folder, $member, $record, 'Launch slot review - '.$row['slot'], $row['kind'],
                        'Repository candidate for editorial and rights review.', [
                            'source' => 'launch-slot-review', 'manifest_sha256' => $fingerprint, 'slot' => $row['slot'],
                        ]);

                    return ['status' => 'created', 'version' => $item->current_version_id];
                });
                $stats[$result['status']]++;
            } catch (Throwable $error) {
                if ($key !== null && ! Asset::query()->where('organization_id', $org->id)->where('object_key', $key)->exists()) {
                    Storage::disk(MediaStorage::PRIVATE_DISK)->delete($key);
                }
                throw $error;
            }
            if ($result['version'] !== null && in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                GenerateMediaRenditions::dispatch($result['version']);
            }
        }

        return $stats;
    }

    /** @return 'ready'|'unchanged'|'reused' */
    private function existing(MediaLibrary $library, string $slot, string $sha, string $fingerprint): string
    {
        if (MediaSlotAssignment::query()->where('organization_id', $library->organization_id)->where('slot_key', $slot)->exists()) {
            throw new DomainException('A slot already has an editorial assignment; review it in the media library.');
        }
        $query = MediaItem::query()->where('organization_id', $library->organization_id)->where('library_id', $library->id)
            ->whereNull('trashed_at');
        $title = 'Launch slot review - '.$slot;
        $matches = (clone $query)->whereRaw('lower(title) = ?', [mb_strtolower($title)])->with(['folder', 'currentVersion.asset'])->limit(2)->get();
        if ($matches->count() > 1) {
            throw new DomainException('Multiple slot candidates need editorial review; nothing was changed.');
        }
        $item = $matches->first();
        if ($item !== null) {
            if ($item->folder->name !== self::FOLDER || ! $this->isPrivateExact($item, $sha)
                || ($item->currentVersion->metadata['source'] ?? null) !== 'launch-slot-review'
                || ($item->currentVersion->metadata['manifest_sha256'] ?? null) !== $fingerprint
                || ($item->currentVersion->metadata['slot'] ?? null) !== $slot) {
                throw new DomainException('An existing slot candidate needs editorial review; it was not changed.');
            }

            return 'unchanged';
        }
        // The earlier eight-asset review and the full slot inventory overlap only here.
        $duplicates = (clone $query)->whereHas('versions.asset', fn ($asset) => $asset->where('sha256', $sha))
            ->with('currentVersion.asset')->get();
        if ($duplicates->isEmpty()) {
            return 'ready';
        }
        if ($duplicates->count() !== 1) {
            throw new DomainException('Multiple matching media records need editorial review.');
        }
        $candidate = $duplicates->first();
        if ($slot === 'site.film.home.poster' && $candidate->title === 'Launch review - hero-poster'
            && ($candidate->currentVersion->metadata['source'] ?? null) === 'launch-review'
            && ($candidate->currentVersion->metadata['manifest_sha256'] ?? null) === self::PRIOR_MANIFEST
            && ($candidate->currentVersion->metadata['role'] ?? null) === 'hero-poster'
            && $this->isPrivateExact($candidate, $sha)) {
            return 'reused';
        }

        throw new DomainException('Matching media bytes already exist; review them in the editor.');
    }

    private function isPrivateExact(MediaItem $item, string $sha): bool
    {
        $asset = $item->currentVersion?->asset;
        if ($asset === null || $asset->sha256 !== $sha || $asset->disk !== MediaStorage::PRIVATE_DISK
            || MediaPublicCopy::query()->where('organization_id', $item->organization_id)->where('item_id', $item->id)->exists()) {
            return false;
        }
        $bytes = Storage::disk(MediaStorage::PRIVATE_DISK)->get($asset->object_key);

        return is_string($bytes) && hash_equals($sha, hash('sha256', $bytes));
    }
}
