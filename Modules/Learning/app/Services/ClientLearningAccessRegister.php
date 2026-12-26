<?php

namespace Modules\Learning\Services;

use App\Contracts\Learning\ClientLearningAccessRecords;
use App\Models\Organization;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ClientLearningAccessRegister implements ClientLearningAccessRecords
{
    public function read(Organization $organization, int $clientId, bool $emailVerified, int $page): array
    {
        $result = DB::table('learning_registrations as r')
            ->join('learning_offerings as o', fn ($join) => $join->on('r.organization_id', 'o.organization_id')->on('r.offering_id', 'o.id'))
            ->leftJoin('learning_grants as g', fn ($join) => $join->on('r.organization_id', 'g.organization_id')->on('r.id', 'g.registration_id')->on('r.user_id', 'g.user_id')->on('r.offering_id', 'g.offering_id')->on('o.release_id', 'g.release_id'))
            ->leftJoin('learning_paid_policies as p', fn ($join) => $join->on('o.organization_id', 'p.organization_id')->on('o.id', 'p.offering_id'))
            ->where('r.organization_id', $organization->id)->where('r.user_id', $clientId)
            ->select(['r.id', 'r.state as registration_state', 'o.title', 'o.mode', 'o.locale', 'g.id as grant_id', 'g.state as grant_state', 'g.starts_at', 'g.ends_at', 'p.id as paid_policy_id'])
            ->selectSub(DB::table('learning_grant_events as events')->selectRaw('COUNT(*)')->whereColumn('events.organization_id', 'g.organization_id')->whereColumn('events.grant_id', 'g.id'), 'grant_revision')
            ->orderByDesc('r.id')->paginate(20, page: $page);
        $now = now();
        $rows = [];
        foreach ($result->items() as $row) {
            $starts = $row->starts_at === null ? null : Carbon::parse($row->starts_at);
            $ends = $row->ends_at === null ? null : Carbon::parse($row->ends_at);
            $state = match (true) {
                $row->grant_id === null => $row->registration_state === 'approved' ? 'unavailable' : $row->registration_state,
                $row->grant_state !== 'active' => $row->grant_state,
                $ends !== null && $ends <= $now => 'expired',
                $starts !== null && $starts > $now => 'not_started',
                ! $emailVerified || $starts === null => 'unavailable',
                $row->paid_policy_id !== null => 'payment_check',
                default => 'active',
            };
            $rows[] = ['id' => (int) $row->id, 'title' => $row->title, 'mode' => $row->mode, 'locale' => $row->locale,
                'state' => $state, 'grantState' => $row->grant_state, 'grantRevision' => (int) $row->grant_revision, 'grantId' => $row->grant_id === null ? null : (int) $row->grant_id,
                'startsAt' => $starts?->toIso8601String(), 'endsAt' => $ends?->toIso8601String()];
        }

        return ['rows' => $rows, 'total' => $result->total(), 'page' => $result->currentPage(), 'perPage' => $result->perPage()];
    }
}
