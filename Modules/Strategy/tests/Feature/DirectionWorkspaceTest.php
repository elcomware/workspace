<?php

namespace Modules\Strategy\Tests\Feature;

use App\Contracts\Delivery\InitiativeProjects;
use App\Contracts\Delivery\NullInitiativeProjects;
use App\Contracts\Strategy\Scorecard;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Unit;
use Modules\Strategy\Actions\RecordKeyResultCheckin;
use Modules\Strategy\Actions\SaveStrategyReview;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Initiative;
use Modules\Strategy\Models\KeyResult;
use Modules\Strategy\Models\KeyResultCheckin;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\ObjectiveLink;
use Modules\Strategy\Models\Stakeholder;
use Modules\Strategy\Models\StakeholderInterest;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Models\StrategyPerspective;
use Modules\Strategy\Models\StrategyReview;
use Modules\Strategy\Services\DirectionDashboardData;
use Modules\Strategy\Services\KpiCalculator;
use Modules\Strategy\Services\PlanningState;
use Tests\TestCase;

final class DirectionWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{founder: User, founderMember: Membership, memberUser: User, regularMember: Membership, ownerUser: User, ownerMember: Membership, org: Organization, unit: Unit, plan: StrategicPlan, annual: AnnualPlan, persp: StrategyPerspective, objective: Objective, kr: KeyResult, kpi: Indicator} */
    private function seedDirectionFixtures(): array
    {
        $founder = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($founder, 'Direction Studio', 'dir-studio', 'XOF');
        $founderMember = Membership::query()->where('organization_id', $org->id)->where('user_id', $founder->id)->firstOrFail();

        $memberUser = User::factory()->create();
        $regularMember = Membership::create([
            'organization_id' => $org->id,
            'user_id' => $memberUser->id,
            'status' => 'active',
        ]);

        $ownerUser = User::factory()->create();
        $ownerMember = Membership::create([
            'organization_id' => $org->id,
            'user_id' => $ownerUser->id,
            'status' => 'active',
        ]);

        $unit = Unit::create(['organization_id' => $org->id, 'code' => 'DEL', 'name' => 'Delivery']);
        $plan = StrategicPlan::create([
            'organization_id' => $org->id,
            'name' => '2026-2028 Horizon',
            'starts' => '2026-01-01',
            'ends' => '2028-12-31',
            'purpose' => 'Deliver durable systems.',
            'mission' => 'Build capable teams.',
            'vision' => 'Sovereign institutions.',
            'values' => ['Handover first', 'Measured quality'],
            'status' => 'active',
            'owner_id' => $founderMember->id,
        ]);
        $annual = AnnualPlan::create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'year' => 2026,
            'unit_id' => $unit->id,
            'owner_id' => $founderMember->id,
        ]);
        $persp = StrategyPerspective::create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'code' => 'financial',
            'name' => 'Financial',
            'position' => 1,
            'color_token' => '--chart-1',
        ]);
        $objective = Objective::create([
            'organization_id' => $org->id,
            'annual_plan_id' => $annual->id,
            'perspective_id' => $persp->id,
            'pillar' => 'purpose',
            'title' => 'Grow recurring revenue',
            'owner_id' => $ownerMember->id,
            'weight' => '100',
            'due_on' => '2026-12-31',
            'period' => '2026',
            'level' => 'company',
            'confidence' => 70,
            'status' => 'on_track',
        ]);
        $kr = KeyResult::create([
            'organization_id' => $org->id,
            'objective_id' => $objective->id,
            'owner_id' => $ownerMember->id,
            'title' => 'Raise recurring revenue',
            'metric_type' => 'currency',
            'unit' => 'M FCFA',
            'baseline' => '40',
            'target' => '80',
            'current_value' => '40',
            'direction' => 'increase',
            'method' => 'latest',
            'confidence' => 60,
            'weight' => '2',
            'due_on' => '2026-12-31',
        ]);
        $kpi = Indicator::create([
            'organization_id' => $org->id,
            'objective_id' => $objective->id,
            'owner_id' => $ownerMember->id,
            'name' => 'Monthly recurring revenue',
            'unit' => 'M FCFA',
            'baseline' => '3',
            'target' => '6',
            'threshold_green' => '5.5',
            'threshold_amber' => '4.5',
            'threshold_red' => '3.5',
            'direction' => 'increase',
            'cadence' => 'monthly',
            'method' => 'Latest',
        ]);

        return compact('founder', 'founderMember', 'memberUser', 'regularMember', 'ownerUser', 'ownerMember', 'org', 'unit', 'plan', 'annual', 'persp', 'objective', 'kr', 'kpi');
    }

    public function test_review_agenda_uses_latest_measurements_with_bounded_queries(): void
    {
        $f = $this->seedDirectionFixtures();
        $otherObjective = $f['objective']->replicate();
        $otherObjective->save();
        $second = $f['kpi']->replicate();
        $second->objective_id = $otherObjective->id;
        $second->save();
        $missing = $f['kpi']->replicate();
        $missing->name = 'Unmeasured indicator';
        $missing->save();

        foreach ([[$f['kpi']->id, '2026-01-31', '5.9'], [$f['kpi']->id, '2026-02-28', '3.2'], [$second->id, '2026-02-28', '0']] as [$indicator, $period, $actual]) {
            Measurement::create([
                'organization_id' => $f['org']->id,
                'indicator_id' => $indicator,
                'period_end' => $period,
                'actual' => $actual,
                'recorded_by' => $f['founderMember']->id,
                'recorded_at' => now(),
            ]);
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $agenda = app(SaveStrategyReview::class)->buildSuggestedAgenda($f['org']->id, $f['plan']->id);
            $count = count(DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }

        expect($count)->toBeLessThanOrEqual(9);
        for ($i = 0; $i < 37; $i++) {
            $extra = $f['kpi']->replicate();
            $extra->name = 'Agenda candidate '.$i;
            $extra->save();
        }
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            app(SaveStrategyReview::class)->buildSuggestedAgenda($f['org']->id, $f['plan']->id);
            expect(count(DB::getQueryLog()))->toBe($count);
        } finally {
            DB::disableQueryLog();
        }
        $items = collect($agenda)->where('kind', 'kpi')->keyBy('ref_id');
        expect($items->get($f['kpi']->id)['notes'])->toContain('Actual 3.2')
            ->and($items->get($second->id)['notes'])->toContain('Actual 0')
            ->and($items->has($missing->id))->toBeFalse();
        Measurement::query()->where('indicator_id', $f['kpi']->id)->whereDate('period_end', '2026-02-28')->update(['actual' => '6']);
        $distinct = collect(app(SaveStrategyReview::class)->buildSuggestedAgenda($f['org']->id, $f['plan']->id))->where('kind', 'kpi')->keyBy('ref_id');
        expect($distinct->has($f['kpi']->id))->toBeFalse()->and($distinct->has($second->id))->toBeTrue();

    }

    public function test_annual_goal_uses_its_own_baseline_direction_and_measure(): void
    {
        $this->travelTo(now()->setDate(2027, 12, 22));
        $f = $this->seedDirectionFixtures();
        $key = (string) Str::uuid();
        $f['objective']->update(['goal_key' => $key]);
        $annual = AnnualPlan::create(['organization_id' => $f['org']->id, 'plan_id' => $f['plan']->id, 'year' => 2027, 'unit_id' => $f['unit']->id, 'owner_id' => $f['founderMember']->id]);
        $next = $f['objective']->replicate();
        $next->annual_plan_id = $annual->id;
        $next->due_on = Carbon::parse('2027-12-31');
        $next->save();
        $indicator = $f['kpi']->replicate();
        $indicator->objective_id = $next->id;
        $indicator->name = 'Response time';
        $indicator->unit = 'days';
        $indicator->direction = 'decrease';
        $indicator->baseline = '20';
        $indicator->target = '10';
        $indicator->save();
        Measurement::create(['organization_id' => $f['org']->id, 'indicator_id' => $indicator->id, 'period_end' => '2027-12-20', 'actual' => '15', 'recorded_by' => $f['founderMember']->id, 'recorded_at' => now()]);
        $state = app(PlanningState::class)->load($f['org']->id);
        $goal = collect($state['goals'])->firstWhere('id', $key);
        $result = PlanningState::annualResult($goal, 2027);
        expect($result['actual'])->toBe(15.0)->and($result['target'])->toBe(10.0)->and($result['progress'])->toBe(50)
            ->and($result['lower'])->toBeTrue()->and($result['symbol'])->toBe('days');
        $this->travelBack();
    }

    public function test_review_agenda_does_not_borrow_objectives_from_another_year(): void
    {
        $f = $this->seedDirectionFixtures();
        $f['objective']->update(['status' => 'off_track']);
        $action = app(SaveStrategyReview::class);
        expect($action->buildSuggestedAgenda($f['org']->id, $f['plan']->id, year: 2025))->toBe([])
            ->and($action->buildSuggestedAgenda($f['org']->id, $f['plan']->id, year: 2027))->toBe([])
            ->and($action->buildSuggestedAgenda($f['org']->id, $f['plan']->id, year: 2026))->not->toBeEmpty();
        $this->travelTo(now()->setDate(2027, 6, 1));
        $props = app(DirectionDashboardData::class)->forOrganization($f['org'], $f['founderMember']);
        expect($props['direction']['activeYear'])->toBe(2027)
            ->and($props['direction']['kpis'])->toBe([])
            ->and($props['direction']['suggestedAgenda'])->toBe([]);
        $this->travelBack();
    }

    public function test_direction_uses_one_planning_history_snapshot_per_request(): void
    {
        $f = $this->seedDirectionFixtures();
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $props = app(DirectionDashboardData::class)->forOrganization($f['org'], $f['founderMember']);
            $queries = collect(DB::getQueryLog());
            $historyQueries = $queries->filter(fn (array $q): bool => str_contains($q['query'], 'from "measurements"') &&
                str_contains($q['query'], 'order by "period_end" asc, "id" asc'))->count();
        } finally {
            DB::disableQueryLog();
        }

        expect($historyQueries)->toBe(1)
            ->and($queries->filter(fn (array $q): bool => str_contains($q['query'], 'from "indicator_source_periods"'))->count())->toBe(1)
            ->and($props['direction']['activePlanId'])->toBe($f['plan']->id)
            ->and($props['strategy']['goals'])->not->toBeEmpty();
        $regular = app(DirectionDashboardData::class)->forOrganization($f['org'], $f['regularMember']);
        expect($regular['admin'])->toBeFalse()->and($regular['moneyAccess'])->toBeFalse();
    }

    public function test_calculates_kpi_threshold_status_across_directions_and_missing_values(): void
    {
        $calc = app(KpiCalculator::class);

        expect($calc->evaluateWithThresholds('increase', 3, 6, 5.8, 5.5, 4.5, 3.5)['status'])->toBe('on_track');
        expect($calc->evaluateWithThresholds('increase', 3, 6, 4.9, 5.5, 4.5, 3.5)['status'])->toBe('at_risk');
        expect($calc->evaluateWithThresholds('increase', 3, 6, 3.2, 5.5, 4.5, 3.5)['status'])->toBe('off_track');
        expect($calc->evaluateWithThresholds('increase', 3, 6, null, 5.5, 4.5, 3.5)['status'])->toBe('missing');

        expect($calc->evaluateWithThresholds('decrease', 22, 12, 11, 13, 17, 21)['status'])->toBe('on_track');
        expect($calc->evaluateWithThresholds('decrease', 22, 12, 15, 13, 17, 21)['status'])->toBe('at_risk');
        expect($calc->evaluateWithThresholds('decrease', 22, 12, 20, 13, 17, 21)['status'])->toBe('off_track');
    }

    public function test_rolls_up_weighted_key_result_progress(): void
    {
        $calc = app(KpiCalculator::class);

        $inc = $calc->keyResultProgress('increase', 40, 80, 60, 'number');
        $dec = $calc->keyResultProgress('decrease', 20, 10, 12, 'number');
        $boolDone = $calc->keyResultProgress('increase', 0, 1, 1, 'boolean');
        $boolOpen = $calc->keyResultProgress('increase', 0, 1, 0, 'boolean');

        expect($inc)->toBe(50.0)
            ->and($dec)->toBe(80.0)
            ->and($boolDone)->toBe(100.0)
            ->and($boolOpen)->toBe(0.0);

        expect($calc->objectiveProgress([
            ['progress' => $inc, 'weight' => 2.0],
            ['progress' => $dec, 'weight' => 1.0],
        ]))->toBe(60.0);
    }

    public function test_enforces_strategy_policies_for_managers_owners_and_non_owners(): void
    {
        $f = $this->seedDirectionFixtures();
        $base = "/work/{$f['org']->slug}/strategy";

        $this->actingAs($f['memberUser'])->post("{$base}/okrs", [
            'plan_id' => $f['plan']->id,
            'title' => 'Unauthorized',
            'unit_id' => $f['unit']->id,
            'owner_id' => $f['regularMember']->id,
        ])->assertForbidden();

        $this->actingAs($f['memberUser'])->post("{$base}/key-results/{$f['kr']->id}/checkins", [
            'observed_on' => now()->toDateString(),
            'value' => 60,
            'confidence' => 70,
        ])->assertForbidden();

        $this->actingAs($f['memberUser'])->post("{$base}/kpis/{$f['kpi']->id}/readings", [
            'date' => now()->toDateString(),
            'value' => 5.0,
            'note' => 'Blocked',
        ])->assertForbidden();

        $this->actingAs($f['ownerUser'])->post("{$base}/key-results/{$f['kr']->id}/checkins", [
            'observed_on' => now()->toDateString(),
            'value' => 68,
            'confidence' => 82,
            'comment' => 'Q4 renewals signed.',
        ])->assertRedirect();

        expect((float) $f['kr']->refresh()->current_value)->toBe(68.0)
            ->and($f['kr']->confidence)->toBe(82);

        $this->actingAs($f['ownerUser'])->post("{$base}/kpis/{$f['kpi']->id}/readings", [
            'date' => now()->toDateString(),
            'value' => 5.6,
            'note' => 'Verified ledger',
        ])->assertRedirect();

        expect(DB::table('measurements')->where('indicator_id', $f['kpi']->id)->count())->toBe(1);
    }

    public function test_works_with_null_delivery_provider_csv_import_and_review_export(): void
    {
        $f = $this->seedDirectionFixtures();
        $base = "/work/{$f['org']->slug}/strategy";

        app()->bind(InitiativeProjects::class, NullInitiativeProjects::class);

        Initiative::create([
            'organization_id' => $f['org']->id,
            'plan_id' => $f['plan']->id,
            'objective_id' => $f['objective']->id,
            'title' => 'Standalone initiative',
            'owner_id' => $f['founderMember']->id,
            'status' => 'active',
            'health' => 'at_risk',
            'budget' => 5000000,
            'spent' => 1200000,
            'progress' => 30,
            'value_score' => 5,
            'effort_score' => 2,
        ]);

        $this->actingAs($f['founder'])->get("{$base}?section=initiatives")
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('direction.deliveryProjects', [])
                ->has('direction.initiatives', 1));

        $today = now()->toDateString();
        $csv = "indicator,date,value,note\nMonthly recurring revenue,{$today},5.9,CSV ok\nUnknown KPI,{$today},10,Should skip\nMonthly recurring revenue,bad-date,4,Should skip";
        $this->actingAs($f['founder'])->post("{$base}/kpis/import", ['csv' => $csv])->assertRedirect();
        expect((float) DB::table('measurements')->where('indicator_id', $f['kpi']->id)->value('actual'))->toBe(5.9);

        app(RecordKeyResultCheckin::class)->handle($f['org'], $f['founderMember'], $f['kr'], [
            'observed_on' => $today,
            'value' => 42,
            'confidence' => 35,
            'comment' => 'Delayed expansion.',
        ]);
        expect($f['objective']->refresh()->status)->toBe('off_track');

        $this->actingAs($f['founder'])->post("{$base}/reviews", [
            'plan_id' => $f['plan']->id,
            'title' => 'Q4 2026 Review',
            'quarter' => 'Q4 2026',
            'scheduled_on' => $today,
            'generate_agenda' => true,
        ])->assertRedirect();

        $review = StrategyReview::query()->where('plan_id', $f['plan']->id)->firstOrFail();
        expect(count($review->agenda ?? []))->toBeGreaterThan(0);

        $this->actingAs($f['founder'])->post("{$base}/reviews/{$review->id}/export")->assertRedirect();
        expect($review->refresh()->exported_document_id)->not->toBeNull();
    }

    public function test_strategy_merge_duplicates_command_is_idempotent_and_preserves_links_and_checkins(): void
    {
        $f = $this->seedDirectionFixtures();
        $goalKey = (string) Str::uuid();
        $otherUnit = Unit::create(['organization_id' => $f['org']->id, 'code' => 'PPL', 'name' => 'People']);
        $otherAnnual = AnnualPlan::create([
            'organization_id' => $f['org']->id,
            'plan_id' => $f['plan']->id,
            'year' => 2026,
            'unit_id' => $otherUnit->id,
            'owner_id' => $f['founderMember']->id,
        ]);

        // Duplicate legacy row (no perspective) holding a measurement, KR check-in, initiative, and link.
        $dupObj = Objective::create([
            'organization_id' => $f['org']->id,
            'annual_plan_id' => $otherAnnual->id,
            'goal_key' => $goalKey,
            'perspective_id' => null,
            'pillar' => 'people',
            'title' => 'Enable teams',
            'owner_id' => $f['ownerMember']->id,
            'weight' => '100',
            'due_on' => '2026-12-31',
        ]);
        $dupInd = Indicator::create([
            'organization_id' => $f['org']->id,
            'objective_id' => $dupObj->id,
            'name' => 'Handover rate',
            'unit' => '%',
            'baseline' => '60',
            'target' => '90',
            'direction' => 'increase',
            'cadence' => 'monthly',
            'method' => 'Latest',
        ]);
        Measurement::create([
            'organization_id' => $f['org']->id,
            'indicator_id' => $dupInd->id,
            'period_end' => '2026-06-30',
            'actual' => '72',
            'recorded_by' => $f['ownerMember']->id,
            'recorded_at' => now(),
            'note' => 'Legacy reading',
        ]);
        $dupKr = KeyResult::create([
            'organization_id' => $f['org']->id,
            'objective_id' => $dupObj->id,
            'title' => 'Runbooks reviewed',
            'metric_type' => 'number',
            'unit' => 'docs',
            'baseline' => '0',
            'target' => '10',
            'current_value' => '4',
            'direction' => 'increase',
            'method' => 'latest',
            'confidence' => 70,
            'weight' => '1',
        ]);
        KeyResultCheckin::create([
            'organization_id' => $f['org']->id,
            'key_result_id' => $dupKr->id,
            'recorded_by' => $f['ownerMember']->id,
            'observed_on' => '2026-06-15',
            'value' => '4',
            'confidence' => 70,
            'comment' => 'Mid-year check',
        ]);
        $dupInit = Initiative::create([
            'organization_id' => $f['org']->id,
            'plan_id' => $f['plan']->id,
            'objective_id' => $dupObj->id,
            'title' => 'Legacy handover initiative',
            'owner_id' => $f['ownerMember']->id,
            'status' => 'active',
            'health' => 'on_track',
            'budget' => 1000000,
            'spent' => 100000,
            'progress' => 20,
            'value_score' => 4,
            'effort_score' => 2,
        ]);
        ObjectiveLink::create([
            'organization_id' => $f['org']->id,
            'plan_id' => $f['plan']->id,
            'from_objective_id' => $dupObj->id,
            'to_objective_id' => $f['objective']->id,
            'label' => 'Drives revenue',
        ]);

        // Canonical row (has perspective).
        $canonObj = Objective::create([
            'organization_id' => $f['org']->id,
            'annual_plan_id' => $f['annual']->id,
            'goal_key' => $goalKey,
            'perspective_id' => $f['persp']->id,
            'pillar' => 'people',
            'title' => 'Enable teams',
            'owner_id' => $f['ownerMember']->id,
            'weight' => '100',
            'due_on' => '2026-12-31',
        ]);
        $canonInd = Indicator::create([
            'organization_id' => $f['org']->id,
            'objective_id' => $canonObj->id,
            'name' => 'Handover rate',
            'unit' => '%',
            'baseline' => '60',
            'target' => '90',
            'direction' => 'increase',
            'cadence' => 'monthly',
            'method' => 'Latest',
        ]);

        $dupStake = Stakeholder::create(['organization_id' => $f['org']->id, 'name' => 'Client Leadership', 'kind' => 'group']);
        $canonStake = Stakeholder::create(['organization_id' => $f['org']->id, 'name' => 'Leadership', 'kind' => 'group']);
        $interest = StakeholderInterest::create([
            'organization_id' => $f['org']->id,
            'stakeholder_id' => $dupStake->id,
            'indicator_id' => $dupInd->id,
            'stake_key' => (string) Str::uuid(),
            'interest' => 'Faster delivery',
            'source' => 'Direct',
            'weight' => '0',
        ]);

        // First run merges 1 objective and 1 stakeholder.
        $exit1 = Artisan::call('strategy:merge-duplicates', ['--organization' => $f['org']->slug]);
        expect($exit1)->toBe(0)
            ->and(Artisan::output())->toContain('Objectives merged: 1. Stakeholders merged: 1.');

        expect($dupObj->refresh()->archived_at)->not->toBeNull()
            ->and($canonObj->refresh()->archived_at)->toBeNull()
            ->and($dupKr->refresh()->objective_id)->toBe($canonObj->id)
            ->and($dupInit->refresh()->objective_id)->toBe($canonObj->id)
            ->and(Measurement::query()->where('indicator_id', $canonInd->id)->count())->toBe(1)
            ->and(KeyResultCheckin::query()->where('key_result_id', $dupKr->id)->count())->toBe(1)
            ->and(ObjectiveLink::query()->where('from_objective_id', $canonObj->id)->where('to_objective_id', $f['objective']->id)->exists())->toBeTrue()
            ->and($dupStake->refresh()->archived_at)->not->toBeNull()
            ->and($interest->refresh()->stakeholder_id)->toBe($canonStake->id)
            ->and($interest->indicator_id)->toBe($canonInd->id);

        // Second run is strictly idempotent (0 merged).
        $exit2 = Artisan::call('strategy:merge-duplicates', ['--organization' => $f['org']->slug]);
        expect($exit2)->toBe(0)
            ->and(Artisan::output())->toContain('Objectives merged: 0. Stakeholders merged: 0.');
    }

    public function test_scorecard_uses_only_its_planning_data_and_stakeholder_years(): void
    {
        $f = $this->seedDirectionFixtures();
        $group = Stakeholder::create(['organization_id' => $f['org']->id, 'name' => 'Clients', 'kind' => 'group']);
        StakeholderInterest::create([
            'organization_id' => $f['org']->id,
            'stakeholder_id' => $group->id,
            'indicator_id' => $f['kpi']->id,
            'stake_key' => (string) Str::uuid(),
            'interest' => 'Service quality',
            'source' => 'Direct',
            'target' => '4',
            'weight' => '0',
        ]);
        $state = app(PlanningState::class)->load($f['org']->id);
        $this->assertSame(2026, $state['stakeholders']['stakes'][0]['targets'][0]['year']);
        $this->assertSame(4.0, $state['stakeholders']['stakes'][0]['targets'][0]['value']);

        DB::enableQueryLog();
        try {
            $scorecard = app(Scorecard::class)->year($f['org']->id, 2026);
            $queries = collect(DB::getQueryLog())->pluck('query');
        } finally {
            DB::disableQueryLog();
        }
        $this->assertSame(1, $scorecard->commitmentsUnreported);
        $this->assertSame(0, $queries->filter(fn (string $sql) => str_contains($sql, 'from "offer_strategies"') || str_contains($sql, 'from "offer_results"'))->count());
        $this->assertSame(1, $queries->filter(fn (string $sql) => str_contains($sql, 'from "indicators"'))->count());
    }

    public function test_decision_reasons_keep_typed_values_and_authored_titles_for_localization(): void
    {
        $fixture = $this->seedDirectionFixtures();
        $fixture['objective']->update(['status' => 'off_track']);
        $fixture['founder']->update(['locale' => 'fr-TG']);
        $this->actingAs($fixture['founder'])
            ->get('/work/dir-studio/strategy')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('direction.decisionsNeeded.0.title', 'Grow recurring revenue')
                ->where('direction.decisionsNeeded.0.reason.type', 'objective')
                ->where('direction.decisionsNeeded.0.reason.confidence', 70)
                ->has('direction.decisionsNeeded.0.reason.progress'));
    }
}
