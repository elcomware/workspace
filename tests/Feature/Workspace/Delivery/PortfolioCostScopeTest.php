<?php

use App\Models\Membership;
use App\Models\Organization;
use Database\Seeders\WorkspaceDemoSeeder;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Services\PortfolioData;
use Tests\Support\PostedProjectExpenseFixture;

it('loads cost rows only for visible projects without reducing the global finder', function () {
    app(WorkspaceDemoSeeder::class)->run();
    $org = Organization::where('slug', 'elcomware-studio')->firstOrFail();
    $member = Membership::where('organization_id', $org->id)->firstOrFail();
    [$visible, $other] = DB::table('projects')->where('organization_id', $org->id)->orderBy('id')->pluck('id')->all();
    $visible = (int) $visible;
    $other = (int) $other;
    $visibleTask = DB::table('tasks')->where('project_id', $visible)->value('id');
    $column = DB::table('board_columns')->insertGetId(['organization_id' => $org->id, 'project_id' => $other, 'name' => 'Queued', 'position' => 0]);
    $otherTask = DB::table('tasks')->insertGetId(['organization_id' => $org->id, 'project_id' => $other, 'column_id' => $column, 'title' => 'Outside task', 'priority' => 2, 'position' => 1]);
    $date = today()->toDateString();
    $log = ['organization_id' => $org->id, 'member_id' => $member->id, 'logged_on' => $date, 'cost' => '25.0000', 'checks_run' => 1, 'checks_passed' => 1];
    $time = ['organization_id' => $org->id, 'member_id' => $member->id, 'worked_on' => $date, 'minutes' => 60, 'billable' => true];
    DB::table('project_delivery_logs')->insert($log + ['project_id' => $visible, 'title' => 'Visible cost']);
    DB::table('time_entries')->insert($time + ['task_id' => $visibleTask]);
    $service = app(PortfolioData::class);
    $before = $service->forOrganization($org, $visible, [(string) $visible]);
    DB::table('project_delivery_logs')->insert($log + ['project_id' => $other, 'title' => 'Outside cost']);
    DB::table('time_entries')->insert($time + ['task_id' => $otherTask]);
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $after = $service->forOrganization($org, $visible, [(string) $visible]);
        $queries = collect(DB::getQueryLog());
    } finally {
        DB::disableQueryLog();
    }
    expect(json_encode($after, JSON_THROW_ON_ERROR))->toBe(json_encode($before, JSON_THROW_ON_ERROR))
        ->and($after['otherProjects'][0]['id'])->toBe((string) $other)
        ->and(array_column($after['performance'][$visible]['entries'], 'title'))->toContain('Visible cost');
    expect(in_array('Outside cost', array_column($after['performance'][$visible]['entries'], 'title'), true))->toBeFalse();
    expect($after['performance'][$visible]['actual']['time'])->toEqual(0.0);
    $timeQuery = $queries->first(fn ($query) => str_contains($query['query'], '"time_entries" as "t"'));
    $logQuery = $queries->first(fn ($query) => str_contains($query['query'], '"project_delivery_logs"'));
    expect($timeQuery['query'] ?? '')->toContain('"j"."project_id" in')
        ->and($logQuery['query'] ?? '')->toContain('"project_id" in');
    $all = $service->forOrganization($org, $other);
    expect(array_column($all['performance'][$other]['entries'], 'title'))->toContain('Outside cost');
});

it('limits charter, approved change and posted account reads to the visible portfolio page', function (): void {
    $this->travelTo(now()->setDate(2026, 6, 10));
    app(WorkspaceDemoSeeder::class)->run();
    $org = Organization::query()->where('slug', 'elcomware-studio')->firstOrFail();
    [$visible, $other] = DB::table('projects')->where('organization_id', $org->id)->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    $member = (int) DB::table('projects')->where('id', $visible)->value('manager_id');
    $day = today()->toDateString();
    $baselineBudget = (float) DB::table('project_baselines')->where('project_id', $visible)->orderByDesc('revision')->value('budget');
    $charter = static function (int $project, string $rate) use ($org, $member, $day): void {
        DB::table('project_charters')->insert([
            'organization_id' => $org->id, 'project_id' => $project, 'starts' => $day, 'sponsor' => 'Synthetic operator',
            'outcome' => 'Synthetic outcome', 'acceptance' => 'Synthetic evidence', 'hourly_rate' => $rate,
            'hours_per_point' => '1', 'daily_hours' => '8', 'review_percent' => 10,
            'approved_at' => now(), 'approved_by' => $member,
        ]);
    };
    $change = static function (int $project, string $delta) use ($org, $member): void {
        $approval = DB::table('approval_requests')->insertGetId([
            'organization_id' => $org->id, 'subject' => 'Synthetic scope change', 'requested_by' => $member,
            'requested_at' => now(), 'status' => 'approved',
        ]);
        DB::table('change_requests')->insert([
            'organization_id' => $org->id, 'project_id' => $project, 'raised_by' => $member,
            'details' => 'Synthetic scope change', 'cost_delta' => $delta, 'days_delta' => 2,
            'approval_id' => $approval, 'decision' => 'Approved', 'decided_by' => $member, 'decided_at' => now(),
        ]);
    };
    $charter($visible, '10');
    $change($visible, '50');
    $task = (int) DB::table('tasks')->where('project_id', $visible)->orderBy('id')->value('id');
    DB::table('time_entries')->insert([
        'organization_id' => $org->id, 'task_id' => $task, 'member_id' => $member,
        'worked_on' => $day, 'minutes' => 60, 'billable' => true,
    ]);
    $journals = PostedProjectExpenseFixture::forSeededOrganization($org);
    $journals->add($visible, 'SYN-VISIBLE-PAGE', '21.5000');
    $data = app(PortfolioData::class);
    $before = $data->forOrganization($org, null, [(string) $visible], includeOutsidePage: false);
    $charter($other, '9000');
    $change($other, '999');
    $journals->add($other, 'SYN-OTHER-PAGE', '103.1250');

    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $after = $data->forOrganization($org, null, [(string) $visible], includeOutsidePage: false);
        $sql = array_column(DB::getQueryLog(), 'query');
        DB::flushQueryLog();
        $data->forOrganization($org, null, [], includeOutsidePage: false);
        $empty = array_column(DB::getQueryLog(), 'query');
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
    expect(json_encode($after['performance'], JSON_THROW_ON_ERROR))->toBe(json_encode($before['performance'], JSON_THROW_ON_ERROR))
        ->and(array_keys($after['performance']))->toBe([$visible])
        ->and($after['performance'][$visible]['actual']['time'])->toEqual(10.0)
        ->and($after['performance'][$visible]['actual']['finance'])->toBe(21.5)
        ->and($after['performance'][$visible]['budget'])->toEqual($baselineBudget + 50.0);
    foreach (['from "change_requests"' => '"project_id" in', 'from "journal_lines" as "l"' => '"l"."project_id" in'] as $family => $scope) {
        $matching = array_values(array_filter($sql, static fn (string $statement): bool => str_contains($statement, $family)));
        expect($matching)->toHaveCount(1);
        expect($matching[0])->toContain($scope);
        expect(array_filter($empty, static fn (string $statement): bool => str_contains($statement, $family)))->toBe([]);
    }
    $time = array_values(array_filter($sql, static fn (string $statement): bool => str_contains($statement, 'from "time_entries" as "t"')));
    expect($time)->toHaveCount(1);
    expect($time[0])->toContain('left join "project_charters" as "c"')
        ->toContain('"c"."organization_id" = "t"."organization_id"')
        ->toContain('"c"."project_id" = "j"."project_id"')
        ->toContain('"j"."project_id" in');
    expect(array_filter([...$sql, ...$empty], static fn (string $statement): bool => str_contains($statement, 'from "project_charters"')))->toBe([]);
    $ordinary = $data->forOrganization($org, $visible, [(string) $visible], includeOutsidePage: false);
    $detail = $data->forOrganization($org, $visible, [(string) $visible], showJournal: true, includeOutsidePage: false);
    expect(array_column($ordinary['performance'][$visible]['entries'], 'title'))->toContain('Posted purchases')
        ->not->toContain('SYN-VISIBLE-PAGE · Synthetic expense detail')
        ->and(array_column($detail['performance'][$visible]['entries'], 'title'))->toContain('SYN-VISIBLE-PAGE · Synthetic expense detail');
});
