<?php

use App\Models\Membership;
use App\Models\Organization;
use Database\Seeders\WorkspaceDemoSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('keeps genuine delivery portfolio metrics without hydrating five populated detail-only relations', function (): void {
    $this->travelTo(now()->setDate(2026, 6, 10));
    app(WorkspaceDemoSeeder::class)->run();
    $org = Organization::query()->where('slug', 'elcomware-studio')->firstOrFail();
    $project = DB::table('projects')->where('organization_id', $org->id)->orderBy('id')->first();
    expect($project)->not->toBeNull();
    $member = Membership::query()->findOrFail($project->manager_id);
    $role = (int) DB::table('roles')->where('organization_id', $org->id)->orderBy('id')->value('id');
    DB::table('project_members')->insertOrIgnore([
        'organization_id' => $org->id, 'project_id' => $project->id, 'member_id' => $member->id, 'role_id' => $role,
    ]);
    // Seed includes one active sprint and genuine forecast on this project.
    $sprint = DB::table('sprints')->where('project_id', $project->id)->where('status', 'active')->first();
    $baseline = DB::table('project_baselines')->where('project_id', $project->id)->first();
    expect($sprint)->not->toBeNull()->and($baseline)->not->toBeNull();
    expect(DB::table('project_forecasts')->where('baseline_id', $baseline->id)->count())->toBeGreaterThan(0);
    [$prior, $task] = DB::table('tasks')->where('project_id', $project->id)->orderBy('id')->limit(2)->pluck('id')->all();
    DB::table('task_dependencies')->insert([
        'organization_id' => $org->id, 'task_id' => $task, 'predecessor_id' => $prior, 'lag_days' => 0, 'dependency_type' => 'FS',
    ]);
    $deliverable = (int) DB::table('deliverables')->where('project_id', $project->id)->orderBy('id')->value('id');
    $version = DB::table('deliverable_versions')->insertGetId([
        'organization_id' => $org->id, 'deliverable_id' => $deliverable, 'file_id' => null, 'revision' => ((int) DB::table('deliverable_versions')->where('deliverable_id', $deliverable)->max('revision')) + 1,
        'published_by' => $member->id, 'published_at' => now(), 'description' => 'Synthetic version detail',
    ]);
    DB::table('version_comments')->insert([
        'organization_id' => $org->id, 'version_id' => $version, 'author' => 'Synthetic reviewer', 'body' => 'Scoped detail comment',
    ]);
    $member->user->forceFill(['email_verified_at' => now()])->save();
    $this->actingAs($member->user);
    $url = '/work/'.$org->slug.'/delivery';
    $families = ['project_members', 'sprints', 'task_dependencies', 'project_forecasts', 'version_comments'];
    $requestWithQueries = function (string $uri): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $response = $this->get($uri);
            $queries = array_column(DB::getQueryLog(), 'query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        return [$response, $queries];
    };
    [$list, $listQueries] = $requestWithQueries($url);
    $list->assertOk()->assertInertia(fn (Assert $page) => $page->component('delivery/index')
        ->where('projects.0.id', (string) $project->id)->where('stats.published_deliverables', 1)
        ->where('performance.'.$project->id.'.budget', fn ($value): bool => (float) $value === (float) $baseline->budget)
        ->has('performance.'.$project->id.'.phases', 1)->has('tasks', 4));
    [$detail, $detailQueries] = $requestWithQueries($url.'?project='.$project->id);
    $detail->assertOk()->assertInertia(fn (Assert $page) => $page->where('projectId', (string) $project->id)
        ->where('projects.0.team.0', (string) $member->id)->where('projects.0.sprintGoal', $sprint->goal)
        ->where('projects.0.versions.0.comments.0.body', 'Scoped detail comment')
        ->where('projects.0.baselines.0.latest_forecast.id', fn ($value): bool => (int) $value > 0)
        ->has('performance.'.$project->id.'.series', 9));
    $props = $detail->viewData('page')['props'];
    $dependent = collect($props['tasks'])->firstWhere('id', (string) $task);
    expect($dependent['after'])->toContain((string) $prior);
    foreach ($families as $family) {
        $hasFamily = static fn (string $sql): bool => str_contains($sql, 'from "'.$family.'"');
        expect(array_filter($detailQueries, $hasFamily))->not->toBe([]);
        expect(array_filter($listQueries, $hasFamily))->toBe([]);
    }
});
