<?php

namespace App\Support;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class PeopleDirectory
{
    public static function version(User $user): string
    {
        return sha1($user->avatar_path.'|'.$user->updated_at?->getTimestamp());
    }

    /** @return array<int,array{id:int,name:string,avatar:?string}> */
    public static function for(int $id): array
    {
        $load = fn (): array => Membership::query()->with('user')->where('organization_id', $id)->where('status', 'active')->get()->mapWithKeys(fn (Membership $m) => [$m->id => ['id' => $m->id, 'name' => $m->user->name, 'avatar' => $m->user->avatar_path ? route('member.avatar', [$m->id, self::version($m->user)], false) : null]])->all();

        // Never put uncommitted membership/name changes into the shared cache.
        return DB::transactionLevel() > 0 ? $load() : Cache::remember(self::key($id), 600, $load);
    }

    public static function forget(Membership $m): void
    {
        foreach ([$m->organization_id, $m->getOriginal('organization_id')] as $id) {
            if ($id) {
                $key = self::key((int) $id);
                DB::afterCommit(static fn () => Cache::forget($key));
            }
        }
    }

    private static function key(int $id): string
    {
        return 'org:'.$id.':people-directory';
    }

    public static function changed(User $u): void
    {
        $u->memberships()->get()->each(fn (Membership $m) => self::forget($m));
    }
}
