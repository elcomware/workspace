<?php

namespace Modules\Access\Queries;

use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use stdClass;

final class StaffInvitationDirectory
{
    /** @return array<string,mixed> */
    public function read(Organization $organization, string $search, string $state, int $page, ?int $id): array
    {
        $now = now();
        $stateSql = "CASE WHEN i.accepted_at IS NOT NULL THEN 'accepted' WHEN i.revoked_at IS NOT NULL THEN 'revoked' WHEN i.expires_at <= ? THEN 'expired' ELSE 'pending' END";
        $base = DB::table('invitations as i')->where('i.organization_id', $organization->id);
        $stats = (clone $base)->selectRaw("{$stateSql} as state, count(*) as total", [$now])->groupBy('state')->pluck('total', 'state');
        $base = $base->join('roles as r', fn ($j) => $j->on('r.organization_id', 'i.organization_id')->on('r.id', 'i.role_id'))
            ->join('memberships as m', fn ($j) => $j->on('m.organization_id', 'i.organization_id')->on('m.id', 'i.invited_by'))
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->leftJoin('units as unit', fn ($j) => $j->on('unit.organization_id', 'i.organization_id')->on('unit.id', 'i.unit_id'))
            ->leftJoin('teams as team', fn ($j) => $j->on('team.organization_id', 'i.organization_id')->on('team.id', 'i.team_id'))
            ->select(['i.id', 'i.email', 'r.title as role', 'unit.name as unit', 'team.name as team', 'i.created_at', 'i.expires_at', 'i.scheduled_expires_at', 'i.accepted_at', 'i.revoked_at', 'u.name as inviter'])->selectRaw("{$stateSql} as state", [$now]);
        $result = (clone $base)->when($search !== '', fn ($q) => $q->where(fn ($f) => $f->whereLike('i.email', '%'.$search.'%')->orWhereLike('r.title', '%'.$search.'%')->orWhereLike('unit.name', '%'.$search.'%')->orWhereLike('team.name', '%'.$search.'%')))
            ->when($state !== 'all', fn ($q) => $q->whereRaw("({$stateSql}) = ?", [$now, $state]))->orderByDesc('i.id')->paginate(20, page: $page);
        $selected = $id === null ? $result->getCollection()->first() : (clone $base)->where('i.id', $id)->first();
        abort_if($id !== null && $selected === null, 404);

        return ['stats' => ['pending' => (int) ($stats['pending'] ?? 0), 'accepted' => (int) ($stats['accepted'] ?? 0), 'expired' => (int) ($stats['expired'] ?? 0), 'revoked' => (int) ($stats['revoked'] ?? 0)], 'rows' => $result->getCollection()->map(fn (stdClass $row): array => $this->row($row))->all(), 'selected' => $selected ? $this->row($selected) : null, 'search' => $search, 'state' => $state, 'page' => $result->currentPage(), 'perPage' => $result->perPage(), 'total' => $result->total()];
    }

    /** @return array<string,mixed> */
    private function row(stdClass $row): array
    {
        return ['id' => (int) $row->id, 'email' => $row->email, 'role' => $row->role, 'unit' => $row->unit, 'team' => $row->team, 'inviter' => $row->inviter, 'created' => Carbon::parse($row->created_at)->toIso8601String(), 'expires' => Carbon::parse($row->scheduled_expires_at ?? $row->expires_at)->toIso8601String(), 'accepted' => $row->accepted_at !== null ? Carbon::parse($row->accepted_at)->toIso8601String() : null, 'revoked' => $row->revoked_at !== null ? Carbon::parse($row->revoked_at)->toIso8601String() : null, 'state' => $row->state];
    }
}
