<?php

namespace Modules\Media\Actions;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Media\Models\Asset;
use Modules\Media\Models\MediaEvent;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaVersion;

final class CreateMediaItem
{
    /**
     * Creates a draft MediaItem, attaches its initial immutable MediaVersion,
     * and assigns current_version_id in one transaction.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function handle(
        Organization $organization,
        MediaFolder $folder,
        Membership $actor,
        Asset $asset,
        string $title,
        string $kind = 'document',
        ?string $changeNote = null,
        array $metadata = [],
        ?int $widthPx = null,
        ?int $heightPx = null,
        ?int $durationMs = null,
        ?int $pages = null,
    ): MediaItem {
        if ($folder->organization_id !== $organization->id
            || $asset->organization_id !== $organization->id
            || $actor->organization_id !== $organization->id) {
            throw new InvalidArgumentException('Folder, asset, and actor must belong to the same organisation.');
        }

        return DB::transaction(function () use (
            $organization,
            $folder,
            $actor,
            $asset,
            $title,
            $kind,
            $changeNote,
            $metadata,
            $widthPx,
            $heightPx,
            $durationMs,
            $pages,
        ): MediaItem {
            $library = MediaLibrary::query()->whereNull('archived_at')->lockForUpdate()->findOrFail($folder->library_id);
            $library->checkCapacity($asset->bytes);
            $library->folders()->whereNull('trashed_at')->findOrFail($folder->id);
            $item = MediaItem::create([
                'organization_id' => $organization->id,
                'library_id' => $folder->library_id,
                'folder_id' => $folder->id,
                'title' => trim($title),
                'kind' => $kind,
                'owner_id' => $actor->id,
                'status' => 'draft',
                'public_id' => (string) Str::uuid(),
                'current_version_id' => null,
            ]);

            $version = MediaVersion::create([
                'organization_id' => $organization->id,
                'item_id' => $item->id,
                'asset_id' => $asset->id,
                'revision' => 1,
                'change_note' => $changeNote,
                'width_px' => $widthPx,
                'height_px' => $heightPx,
                'duration_ms' => $durationMs,
                'pages' => $pages,
                'metadata' => $metadata,
                'created_by' => $actor->id,
            ]);

            $status = $asset->scan_status === 'clean' ? 'ready' : 'processing';

            $item->update([
                'current_version_id' => $version->id,
                'status' => $status,
            ]);

            MediaEvent::create([
                'organization_id' => $organization->id,
                'library_id' => $folder->library_id,
                'item_id' => $item->id,
                'member_id' => $actor->id,
                'action' => 'version',
                'outcome' => 'allowed',
                'request_id' => (string) Str::uuid(),
                'occurred_at' => now(),
                'context' => ['revision' => 1, 'status' => $status],
            ]);

            return $item->refresh();
        });
    }
}
