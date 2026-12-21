<?php

namespace Modules\Strategy\Console\Commands;

use App\Models\Organization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Initiative;
use Modules\Strategy\Models\KeyResult;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\ObjectiveLink;
use Modules\Strategy\Models\Stakeholder;
use Modules\Strategy\Models\StakeholderInterest;
use Modules\Strategy\Models\StakeholderReading;

final class MergeStrategyDuplicates extends Command
{
    protected $signature = 'strategy:merge-duplicates {--organization= : Organization id or slug to scope the merge}';

    protected $description = 'Merge duplicate objectives and stakeholders onto canonical records, preserving links, measurements, check-ins, and archiving duplicates.';

    public function handle(): int
    {
        $orgOption = $this->option('organization');
        $query = Organization::query()->orderBy('id');
        if (is_string($orgOption) && trim($orgOption) !== '') {
            $query->where(static function ($q) use ($orgOption): void {
                if (ctype_digit($orgOption)) {
                    $q->where('id', (int) $orgOption);
                } else {
                    $q->where('slug', $orgOption);
                }
            });
        }

        $orgs = $query->get();
        $totalObjectivesMerged = 0;
        $totalStakeholdersMerged = 0;

        foreach ($orgs as $org) {
            [$objMerged, $stakeMerged] = DB::transaction(fn (): array => [
                $this->mergeObjectives($org->id),
                $this->mergeStakeholders($org->id),
            ]);
            $totalObjectivesMerged += $objMerged;
            $totalStakeholdersMerged += $stakeMerged;
            $this->line("{$org->slug}: {$objMerged} duplicate objectives merged, {$stakeMerged} duplicate stakeholders merged.");
        }

        $this->info("Done. Objectives merged: {$totalObjectivesMerged}. Stakeholders merged: {$totalStakeholdersMerged}.");

        return self::SUCCESS;
    }

    private function mergeObjectives(int $organizationId): int
    {
        $rows = Objective::query()
            ->join('annual_plans as ap', 'ap.id', '=', 'objectives.annual_plan_id')
            ->where('objectives.organization_id', $organizationId)
            ->whereNull('objectives.archived_at')
            ->whereNotNull('objectives.goal_key')
            ->orderBy('objectives.id')
            ->get([
                'objectives.*',
                'ap.plan_id as plan_id',
                'ap.year as plan_year',
            ]);

        $objIds = $rows->pluck('id')->all();
        $krCounts = $objIds === [] ? collect() : KeyResult::query()
            ->where('organization_id', $organizationId)
            ->whereIn('objective_id', $objIds)
            ->selectRaw('objective_id, count(*) as c')
            ->groupBy('objective_id')
            ->pluck('c', 'objective_id');

        /** @var array<string, list<Objective>> $groups */
        $groups = [];
        foreach ($rows as $row) {
            $key = $row->getAttribute('plan_id').':'.$row->getAttribute('plan_year').':'.$row->goal_key;
            $groups[$key][] = $row;
        }

        $merged = 0;
        $now = now();

        foreach ($groups as $group) {
            if (count($group) < 2) {
                continue;
            }

            usort($group, static function (Objective $a, Objective $b) use ($krCounts): int {
                $scoreA = ($a->perspective_id !== null ? 100000 : 0) + ((int) ($krCounts->get($a->id) ?? 0) * 100) + $a->id;
                $scoreB = ($b->perspective_id !== null ? 100000 : 0) + ((int) ($krCounts->get($b->id) ?? 0) * 100) + $b->id;

                return $scoreB <=> $scoreA;
            });

            $canonical = array_shift($group);
            foreach ($group as $dup) {
                $this->mergeObjectiveIndicators($organizationId, $dup->id, $canonical->id);

                KeyResult::query()
                    ->where('organization_id', $organizationId)
                    ->where('objective_id', $dup->id)
                    ->update(['objective_id' => $canonical->id]);

                Initiative::query()
                    ->where('organization_id', $organizationId)
                    ->where('objective_id', $dup->id)
                    ->update(['objective_id' => $canonical->id]);

                Objective::query()
                    ->where('organization_id', $organizationId)
                    ->where('parent_id', $dup->id)
                    ->update(['parent_id' => $canonical->id]);

                $this->repointObjectiveLinks($organizationId, $dup->id, $canonical->id);

                $dup->update(['archived_at' => $now]);
                $merged++;
            }
        }

        return $merged;
    }

    private function mergeObjectiveIndicators(int $organizationId, int $fromObjId, int $toObjId): void
    {
        $canonicalIndicators = Indicator::query()
            ->where('organization_id', $organizationId)
            ->where('objective_id', $toObjId)
            ->get()
            ->keyBy(static fn (Indicator $i): string => mb_strtolower(trim($i->name)));

        $dupIndicators = Indicator::query()
            ->where('organization_id', $organizationId)
            ->where('objective_id', $fromObjId)
            ->get();

        foreach ($dupIndicators as $dupInd) {
            $nameKey = mb_strtolower(trim($dupInd->name));
            $canonInd = $canonicalIndicators->get($nameKey);

            if (! $canonInd instanceof Indicator) {
                $dupInd->update(['objective_id' => $toObjId]);
                $canonicalIndicators->put($nameKey, $dupInd);

                continue;
            }

            // Move measurements that don't collide on period_end.
            $existingDates = Measurement::query()
                ->where('organization_id', $organizationId)
                ->where('indicator_id', $canonInd->id)
                ->pluck('period_end')
                ->map(static fn ($d): string => substr((string) $d, 0, 10))
                ->all();
            $dateSet = array_fill_keys($existingDates, true);

            $dupMeasurements = Measurement::query()
                ->where('organization_id', $organizationId)
                ->where('indicator_id', $dupInd->id)
                ->get();
            foreach ($dupMeasurements as $m) {
                $dStr = $m->period_end->toDateString();
                if (isset($dateSet[$dStr])) {
                    $m->delete();
                } else {
                    $m->update(['indicator_id' => $canonInd->id]);
                    $dateSet[$dStr] = true;
                }
            }

            // Move stakeholder interests (and their readings!) without losing history.
            $dupInterests = StakeholderInterest::query()
                ->where('organization_id', $organizationId)
                ->where('indicator_id', $dupInd->id)
                ->get();
            foreach ($dupInterests as $si) {
                $existing = $si->stake_key !== null ? StakeholderInterest::query()
                    ->where('organization_id', $organizationId)
                    ->where('stake_key', $si->stake_key)
                    ->where('indicator_id', $canonInd->id)
                    ->first() : null;
                if ($existing instanceof StakeholderInterest) {
                    $this->moveStakeholderReadings($organizationId, $si->id, $existing->id);
                    $si->delete();
                } else {
                    $si->update(['indicator_id' => $canonInd->id]);
                }
            }

            $dupInd->delete();
        }
    }

    private function repointObjectiveLinks(int $organizationId, int $fromObjId, int $toObjId): void
    {
        $links = ObjectiveLink::query()
            ->where('organization_id', $organizationId)
            ->where(static function ($q) use ($fromObjId): void {
                $q->where('from_objective_id', $fromObjId)
                    ->orWhere('to_objective_id', $fromObjId);
            })
            ->get();

        foreach ($links as $link) {
            $newFrom = $link->from_objective_id === $fromObjId ? $toObjId : $link->from_objective_id;
            $newTo = $link->to_objective_id === $fromObjId ? $toObjId : $link->to_objective_id;

            if ($newFrom === $newTo) {
                $link->delete();

                continue;
            }

            $exists = ObjectiveLink::query()
                ->where('organization_id', $organizationId)
                ->where('from_objective_id', $newFrom)
                ->where('to_objective_id', $newTo)
                ->where('id', '!=', $link->id)
                ->exists();
            if ($exists) {
                $link->delete();
            } else {
                $link->update(['from_objective_id' => $newFrom, 'to_objective_id' => $newTo]);
            }
        }
    }

    private function mergeStakeholders(int $organizationId): int
    {
        $rows = Stakeholder::query()
            ->where('organization_id', $organizationId)
            ->whereNull('archived_at')
            ->orderBy('id')
            ->get();

        $merged = 0;
        $now = now();

        // 1. Merge exact case-insensitive duplicate stakeholder names.
        /** @var array<string, list<Stakeholder>> $byName */
        $byName = [];
        foreach ($rows as $row) {
            $key = mb_strtolower(trim($row->name));
            $byName[$key][] = $row;
        }

        $activeByName = [];
        foreach ($byName as $key => $group) {
            usort($group, static function (Stakeholder $a, Stakeholder $b) use ($organizationId): int {
                $ca = StakeholderInterest::query()->where('organization_id', $organizationId)->where('stakeholder_id', $a->id)->count();
                $cb = StakeholderInterest::query()->where('organization_id', $organizationId)->where('stakeholder_id', $b->id)->count();

                return ($cb <=> $ca) ?: ($a->id <=> $b->id);
            });
            $canonical = array_shift($group);
            $activeByName[$key] = $canonical;
            foreach ($group as $dup) {
                $this->moveStakeholderInterests($organizationId, $dup->id, $canonical->id);
                $dup->update(['archived_at' => $now]);
                $merged++;
            }
        }

        // 2. Merge legacy "Client Leadership" into "Leadership" when both exist.
        if (isset($activeByName['client leadership'], $activeByName['leadership'])) {
            $dup = $activeByName['client leadership'];
            $canon = $activeByName['leadership'];
            $this->moveStakeholderInterests($organizationId, $dup->id, $canon->id);
            $dup->update(['archived_at' => $now]);
            $merged++;
        }

        return $merged;
    }

    private function moveStakeholderInterests(int $organizationId, int $fromId, int $toId): void
    {
        $interests = StakeholderInterest::query()
            ->where('organization_id', $organizationId)
            ->where('stakeholder_id', $fromId)
            ->get();

        foreach ($interests as $interest) {
            $existing = $interest->stake_key !== null ? StakeholderInterest::query()
                ->where('organization_id', $organizationId)
                ->where('stakeholder_id', $toId)
                ->where('stake_key', $interest->stake_key)
                ->where('indicator_id', $interest->indicator_id)
                ->first() : null;
            if ($existing instanceof StakeholderInterest) {
                $this->moveStakeholderReadings($organizationId, $interest->id, $existing->id);
                $interest->delete();
            } else {
                $interest->update(['stakeholder_id' => $toId]);
            }
        }
    }

    private function moveStakeholderReadings(int $organizationId, int $fromInterestId, int $toInterestId): void
    {
        $existingDates = StakeholderReading::query()
            ->where('organization_id', $organizationId)
            ->where('interest_id', $toInterestId)
            ->pluck('observed_on')
            ->map(static fn ($d): string => substr((string) $d, 0, 10))
            ->all();
        $dateSet = array_fill_keys($existingDates, true);

        $readings = StakeholderReading::query()
            ->where('organization_id', $organizationId)
            ->where('interest_id', $fromInterestId)
            ->get();

        foreach ($readings as $reading) {
            $dStr = $reading->observed_on->toDateString();
            if (isset($dateSet[$dStr])) {
                $reading->delete();
            } else {
                $reading->update(['interest_id' => $toInterestId]);
                $dateSet[$dStr] = true;
            }
        }
    }
}
