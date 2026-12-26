<?php

namespace Modules\Access\Services;

use App\Contracts\Access\MembershipScopes;
use App\Models\Membership;
use Illuminate\Support\Facades\DB;

final class MembershipScopeDirectory implements MembershipScopes
{
    public function forMember(Membership $member): array
    {
        if ($member->status !== 'active') {
            return ['roleIds' => [], 'teamIds' => [], 'unitIds' => []];
        }
        $now = now();
        $current = DB::table('role_assignments')->where('organization_id', $member->organization_id)->where('member_id', $member->id)
            ->where('starts', '<=', $now)->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>', $now));
        $roles = (clone $current)->whereNull('unit_id')->whereNull('team_id')->distinct()->pluck('role_id');
        $units = (clone $current)->whereNotNull('unit_id')->whereNull('team_id')->distinct()->pluck('unit_id');
        $teams = DB::table('team_members')->where('organization_id', $member->organization_id)->where('member_id', $member->id)
            ->where('starts', '<', $now->copy()->addDay()->toDateString())->where(fn ($q) => $q->whereNull('ends')->orWhere('ends', '>=', $now->toDateString()))
            ->distinct()->pluck('team_id');

        return [
            'roleIds' => array_values($roles->map(static fn (mixed $id): int => (int) $id)->all()),
            'teamIds' => array_values($teams->map(static fn (mixed $id): int => (int) $id)->all()),
            'unitIds' => array_values($units->map(static fn (mixed $id): int => (int) $id)->all()),
        ];
    }
}
