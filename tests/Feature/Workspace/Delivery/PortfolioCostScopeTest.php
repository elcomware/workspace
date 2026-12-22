<?php

use App\Models\Membership;
use App\Models\Organization;
use Database\Seeders\WorkspaceDemoSeeder;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Services\PortfolioData;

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
    $timeQuery = $queries->first(fn ($query) => str_contains($query['query'], '"time_entries" as "t"'));
    $logQuery = $queries->first(fn ($query) => str_contains($query['query'], '"project_delivery_logs"'));
    expect($timeQuery['query'] ?? '')->toContain('"j"."project_id" in')
        ->and($logQuery['query'] ?? '')->toContain('"project_id" in');
    $all = $service->forOrganization($org, $other);
    expect(array_column($all['performance'][$other]['entries'], 'title'))->toContain('Outside cost');
});
