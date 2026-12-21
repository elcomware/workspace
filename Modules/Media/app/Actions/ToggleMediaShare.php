<?php

namespace Modules\Media\Actions;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaShare;
use Modules\Media\Services\ProjectPrivacy;

/**
 * Shares an item's current version for client review (a 30-day share link),
 * or makes it private again by revoking every active share.
 */
final class ToggleMediaShare
{
    /** @return bool Whether the version is shared afterwards. */
    public function handle(User $actor, MediaItem $item): bool
    {
        $library = MediaLibrary::query()->findOrFail($item->library_id);
        Gate::forUser($actor)->authorize('createFolder', $library);
        abort_if($item->trashed_at !== null || $item->current_version_id === null, 404);
        $versionId = $item->current_version_id;

        return DB::transaction(function () use ($actor, $item, $versionId, $library): bool {
            $active = MediaShare::query()
                ->where('organization_id', $item->organization_id)
                ->where('version_id', $versionId)
                ->whereNull('revoked_at')
                ->where('expires_at', '>', now())
                ->lockForUpdate()
                ->get();

            if ($active->isNotEmpty()) {
                MediaShare::query()->whereIn('id', $active->pluck('id'))->update(['revoked_at' => now()]);

                return false;
            }

            ProjectPrivacy::ensureShareable($library, $item);
            $member = Membership::query()
                ->where('organization_id', $item->organization_id)
                ->where('user_id', $actor->id)
                ->where('status', 'active')
                ->firstOrFail();

            MediaShare::create([
                'organization_id' => $item->organization_id,
                'version_id' => $versionId,
                'issued_by' => $member->id,
                'token_hash' => hash('sha256', Str::random(48)),
                'expires_at' => now()->addDays(30),
                'downloads' => 0,
            ]);

            return true;
        });
    }
}
