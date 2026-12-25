<?php

namespace Modules\Learning\Services;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\CurriculumRelease;
use Modules\Learning\Models\LearningCompletionPolicy;
use Modules\Learning\Models\LearningOffering;

final class OfferingWorkspace
{
    /** @return array<string,mixed> */
    public function load(Organization $organization, ?int $root, ?int $offeringId, int $page, int $registrationPage): array
    {
        $query = DB::table('learning_offerings as o')->where('o.organization_id', $organization->id)
            ->select('o.*')->selectSub(DB::table('learning_registrations as r')->selectRaw('COUNT(*)')->whereColumn('r.organization_id', 'o.organization_id')->whereColumn('r.offering_id', 'o.id')->where('r.state', 'approved'), 'confirmed');
        $offerings = $query->orderByDesc('o.id')->paginate(12, ['*'], 'page', $page);
        $selected = $offeringId === null ? null : LearningOffering::query()->where('organization_id', $organization->id)->whereKey($offeringId)->firstOrFail();
        $facilitators = [];
        $completionPolicy = null;
        $paidPolicy = null;
        $paidSeats = [];
        $registrations = ['rows' => [], 'total' => 0, 'page' => 1, 'lastPage' => 1];
        if ($selected !== null) {
            $paid = DB::table('learning_paid_policies')->where('organization_id', $organization->id)->where('offering_id', $selected->id)->first();
            if ($paid !== null) {
                $paidPolicy = ['code' => $paid->offer_code, 'currency' => $paid->currency, 'total' => (string) $paid->total, 'minorUnits' => (int) $paid->minor_units, 'holdMinutes' => (int) $paid->hold_minutes, 'accessDays' => $paid->access_days === null ? null : (int) $paid->access_days];
                $seatStates = DB::table('learning_paid_seats')->where('organization_id', $organization->id)->where('offering_id', $selected->id)->selectRaw("CASE WHEN state = 'held' AND expires_at <= ? THEN 'expired' ELSE state END AS state", [now()]);
                $paidSeats = DB::query()->fromSub($seatStates, 'seat_states')->selectRaw('state, COUNT(*) AS total')->groupBy('state')->pluck('total', 'state')->map(fn ($count) => (int) $count)->all();
            }
            $policy = LearningCompletionPolicy::query()->where('organization_id', $organization->id)->where('offering_id', $selected->id)->first();
            if ($policy !== null) {
                $completionPolicy = ['rule' => $policy->rule, 'frozen' => $policy->frozen_at !== null, 'requiredAssessments' => count($policy->requirements['assessments'] ?? [])];
            }
            $facilitators = DB::table('learning_facilitators as f')->join('memberships as m', fn ($join) => $join->on('f.organization_id', 'm.organization_id')->on('f.membership_id', 'm.id'))->join('users as u', 'm.user_id', 'u.id')->where('f.organization_id', $organization->id)->where('f.offering_id', $selected->id)->where('f.active', true)->orderBy('u.name')->limit(100)->get(['m.id', 'u.name', 'm.status'])->all();
            $list = DB::table('learning_registrations as r')->join('users as u', 'r.user_id', '=', 'u.id')->leftJoin('learning_grants as g', fn ($join) => $join->on('r.organization_id', 'g.organization_id')->on('r.id', 'g.registration_id'))
                ->where('r.organization_id', $organization->id)->where('r.offering_id', $selected->id)->orderByDesc('r.id')->paginate(20, ['r.id', 'u.name', 'u.email', 'r.state', 'r.created_at', 'g.id as grant_id', 'g.state as grant_state', 'g.starts_at', 'g.ends_at'], 'registrationPage', $registrationPage);
            $registrations = ['rows' => $list->items(), 'total' => $list->total(), 'page' => $list->currentPage(), 'lastPage' => $list->lastPage()];
        }
        $creation = null;
        if ($root !== null) {
            $release = CurriculumRelease::query()->where('organization_id', $organization->id)->where('root_node_id', $root)->orderByDesc('revision')->firstOrFail();
            $courses = [];
            foreach ($release->snapshot as $node) {
                if (! in_array($node['kind'], ['programme', 'course'], true)) {
                    continue;
                }
                $titles = [];
                foreach ($release->locales as $locale) {
                    $titles[$locale] = $node['translations'][$locale]['title'];
                }
                $courses[] = ['id' => $node['id'], 'titles' => $titles];
            }
            $creation = ['root' => $root, 'releaseId' => $release->id, 'revision' => $release->revision, 'locales' => $release->locales, 'courses' => $courses];
        }

        return ['offerings' => ['rows' => $offerings->items(), 'total' => $offerings->total(), 'page' => $offerings->currentPage(), 'lastPage' => $offerings->lastPage()],
            'selected' => $selected?->only(['id', 'title', 'locale', 'mode', 'state', 'capacity', 'starts_at', 'ends_at', 'public_key']), 'registrations' => $registrations, 'creation' => $creation, 'facilitators' => $facilitators, 'completionPolicy' => $completionPolicy, 'paidPolicy' => $paidPolicy, 'paidSeats' => $paidSeats];
    }
}
