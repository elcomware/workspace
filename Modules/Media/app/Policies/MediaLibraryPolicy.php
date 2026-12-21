<?php

namespace Modules\Media\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\DB;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Queries\OwnedLibraries;

final class MediaLibraryPolicy
{
    public function __construct(private OwnedLibraries $libraries) {}

    public function view(User $actor, MediaLibrary $library): Response
    {
        return $actor->hasVerifiedEmail() && $this->libraries->forUser($actor)->whereKey($library->id)->exists()
            ? Response::allow() : Response::denyAsNotFound();
    }

    public function createFolder(User $actor, MediaLibrary $library): Response
    {
        if ($library->team_icon === null) {
            return $this->view($actor, $library);
        }

        return $this->role($actor, $library, ['contributor', 'manager']);
    }

    public function manage(User $actor, MediaLibrary $library): Response
    {
        return $this->role($actor, $library, ['manager']);
    }

    /** @param list<string> $roles */
    private function role(User $actor, MediaLibrary $library, array $roles): Response
    {
        return $actor->hasVerifiedEmail() && $library->team_icon !== null && ! $library->archived_at &&
        DB::table('media_space_members as sm')->join('memberships as m', 'm.id', '=', 'sm.member_id')->where('sm.library_id', $library->id)->where('m.user_id', $actor->id)->where('m.status', 'active')->whereIn('sm.role', $roles)->exists()
        ? Response::allow() : Response::denyAsNotFound();
    }
}
