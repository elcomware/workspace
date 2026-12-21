<?php

namespace Modules\Media\Services\Contracts;

use App\Contracts\Media\MediaAssets;
use App\Contracts\Media\MediaSelections;
use App\Models\Membership;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Media\Actions\AttachMediaToRecord;
use Modules\Media\Models\MediaAttachment;
use Modules\Media\Models\MediaVersion;
use Modules\Media\Queries\OwnedLibraries;

final class LibrarySelections implements MediaSelections
{
    public function __construct(private OwnedLibraries $libraries, private MediaAssets $assets, private AttachMediaToRecord $attach) {}

    public function resolve(Membership $actor, string $space, int $itemId, bool $image = true): array
    {
        $row = DB::table('media_items as i')->join('media_versions as v', 'v.id', '=', 'i.current_version_id')->join('assets as a', 'a.id', '=', 'v.asset_id')->where('i.organization_id', $actor->organization_id)->where('i.id', $itemId)->whereNull('i.trashed_at')->where('a.scan_status', 'clean')->whereIn('i.library_id', $this->libraries->forUser($actor->user)->select('id')->where('code', $space))->when($image, fn ($q) => $q->where('i.kind', 'image')->where('a.media_type', 'like', 'image/%'))->first(['i.title', 'v.asset_id', 'v.id']);
        if (! $row) {
            throw ValidationException::withMessages(['media' => 'Select an available file from the correct space.']);
        }
        $public = $this->assets->publicUrl($actor->organization_id, (int) $row->asset_id);
        if ($space === 'website' && ! $public) {
            throw ValidationException::withMessages(['media' => 'Publish the website image before using it.']);
        }

        return ['id' => $itemId, 'title' => $row->title, 'asset_id' => (int) $row->asset_id, 'version_id' => (int) $row->id, 'public_url' => $public, 'url' => $public ?? '/media/items/'.$itemId.($image ? '/preview' : '/download')];
    }

    public function sync(Membership $actor, string $type, int $id, string $group, array $versions): void
    {
        DB::transaction(function () use ($actor, $type, $id, $group, $versions) {
            MediaAttachment::query()->where('organization_id', $actor->organization_id)->where('mediable_type', $type)->where('mediable_id', $id)->where('collection', 'like', $group.':%')->delete();
            foreach ($versions as $slot => $versionId) {
                $version = MediaVersion::where('organization_id', $actor->organization_id)->findOrFail($versionId);
                $this->attach->handle($version, $type, $id, $group.':'.$slot, 0, $actor);
            }
        });
    }
}
