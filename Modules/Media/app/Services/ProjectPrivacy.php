<?php

namespace Modules\Media\Services;

use App\Contracts\Media\AssetsRestricted;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Services\DigitalReleases\PrivateReleaseEligibility;

final class ProjectPrivacy
{
    public static function internal(MediaLibrary $library): MediaFolder
    {
        $folder = $library->folders()->whereNull('parent_id')->whereNull('trashed_at')->whereRaw("lower(name) = 'internal'")->first();
        if ($library->scope_type !== 'project' || ! $folder) {
            throw ValidationException::withMessages(['internal' => 'This space has no Internal project folder.']);
        }

        return $folder;
    }

    public static function restricted(MediaLibrary $library, MediaFolder $folder): bool
    {
        if ($library->scope_type !== 'project') {
            return false;
        }

        return $library->folders()->whereIn('id', array_filter([...explode('/', $folder->path), $folder->id]))->whereRaw("lower(name) = 'internal'")->exists();
    }

    public static function ensureShareable(MediaLibrary $library, MediaItem $item): void
    {
        if ($library->code === PrivateReleaseEligibility::SPACE) {
            throw ValidationException::withMessages(['item' => 'Private commercial release files cannot use ordinary sharing links.']);
        }
        if ($library->scope_type === 'project' && self::restricted($library, $library->folders()->findOrFail($item->folder_id))) {
            throw ValidationException::withMessages(['item' => 'Files in Internal cannot be shared.']);
        }
    }

    public static function restrict(MediaItem $item): void
    {
        $assets = $item->versions()->pluck('asset_id', 'id');
        DB::table('media_shares')->whereIn('version_id', $assets->keys())->whereNull('revoked_at')->update(['revoked_at' => now()]);
        app(PublicCopies::class)->withdraw($item);
        event(new AssetsRestricted($item->organization_id, array_values($assets->all())));
    }
}
