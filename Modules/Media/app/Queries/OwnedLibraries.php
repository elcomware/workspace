<?php

namespace Modules\Media\Queries;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Media\Models\MediaLibrary;

final class OwnedLibraries
{
    /** @return Builder<MediaLibrary> */
    public function forUser(User $actor): Builder
    {
        $memberships = DB::table('memberships')->select('id')
            ->where('user_id', $actor->id)->where('status', 'active')
            ->whereColumn('memberships.organization_id', 'media_libraries.organization_id');

        $grantedLibraries = DB::table('media_grants')
            ->select('media_grants.library_id')
            ->join('memberships', 'memberships.id', '=', 'media_grants.member_id')
            ->where('memberships.user_id', $actor->id)
            ->where('memberships.status', 'active')
            ->whereColumn('media_grants.organization_id', 'media_libraries.organization_id')
            ->where('media_grants.action', 'list')
            ->where('media_grants.effect', 'allow')
            ->whereNull('media_grants.revoked_at');

        $team = DB::table('media_space_members')->select('library_id')->whereIn('member_id', $memberships);

        return MediaLibrary::query()->whereNull('archived_at')->where(static function (Builder $q) use ($memberships, $grantedLibraries, $team): void {
            $q->whereIn('owner_id', $memberships)
                ->orWhereIn('id', $team)
                ->orWhere(fn ($q) => $q->whereNotNull('team_icon')->where('visibility', 'organisation')->whereExists($memberships))
                ->orWhere(fn ($q) => $q->whereNull('team_icon')->whereIn('id', $grantedLibraries));
        });
    }
}
