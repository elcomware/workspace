<?php

use App\Models\Membership;
use App\Models\Organization;
use Database\Seeders\WorkspaceDemoSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Services\PortfolioData;

it('uses one visible portfolio project, task and baseline graph with identical metrics', function (): void {
    app(WorkspaceDemoSeeder::class)->run();
    $org = Organization::query()->where('slug', 'elcomware-studio')->firstOrFail();
    $member = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $expectedId = (string) Project::query()->where('organization_id', $org->id)->orderBy('id')->skip(1)->value('id');
    expect($expectedId)->not->toBe('');
    $url = '/work/'.$org->slug.'/delivery';
    $query = http_build_query(['table' => json_encode(['page' => 2, 'perPage' => 1], JSON_THROW_ON_ERROR)]);
    $member->user->forceFill(['email_verified_at' => now()])->save();
    $this->actingAs($member->user);
    $expected = app(PortfolioData::class)->forOrganization($org, null, [$expectedId], includeOutsidePage: false);
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $response = $this->get($url.'?'.$query);
        $queries = array_column(DB::getQueryLog(), 'query');
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
    $response->assertOk()->assertInertia(fn (Assert $page) => $page->component('delivery/index')
        ->where('portfolioPage.ids.0', $expectedId)->where('projects.0.id', $expectedId)->has('projects', 1));
    $read = json_decode(json_encode($response->viewData('page'), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
    expect($read['props']['performance'])->toBe(json_decode(json_encode($expected['performance'], JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR));
    $queries = array_map(static fn (string $sql): string => strtolower(str_replace(['"', '`'], '', $sql)), $queries);

    // Match emitted model hydration + exact eager relation queries, not report aggregates,
    // summary/filter/facets, permission snapshots, middleware or another workspace caller.
    $matches = static fn (string $prefix): array => array_filter($queries, static fn (string $sql): bool => str_starts_with($sql, $prefix));
    $projectHydration = array_filter($matches('select * from projects where '), static fn (string $sql): bool => str_contains($sql, 'projects.id in (') && str_contains($sql, 'organization_id = ?'));
    expect($projectHydration)->toHaveCount(1)
        ->and($matches('select * from tasks where tasks.project_id in'))->toHaveCount(1)
        ->and($matches('select * from project_baselines where project_baselines.project_id in'))->toHaveCount(1)
        ->and($matches('select * from project_phases where project_phases.project_id in'))->toHaveCount(1);

    // Selected and unpaginated modes retain their existing props and are never optimized by this slice.
    $this->get($url.'?project='.$expectedId)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('delivery/project')
        ->where('projectId', $expectedId)->where('portfolioPage', null)->has('performance.'.$expectedId.'.series', 9)->has('control'));
    $this->get($url.'?project='.$expectedId, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) hash_file('xxh128', public_path('build/manifest.json')), 'X-Inertia-Partial-Component' => 'delivery/project', 'X-Inertia-Partial-Data' => 'work'])
        ->assertOk()->assertJsonPath('component', 'delivery/project')->assertJsonStructure(['props' => ['work']]);
    $this->get($url.'?project='.$expectedId, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) hash_file('xxh128', public_path('build/manifest.json')), 'X-Inertia-Partial-Component' => 'delivery/index', 'X-Inertia-Partial-Data' => 'work'])
        ->assertOk()->assertJsonPath('component', 'delivery/project')->assertJsonStructure(['props' => ['organization', 'projectId', 'work']]);
    $this->get($url.'?view=board')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('delivery/project')
        ->where('view', 'board')->where('portfolioPage', null));
    foreach (['control', 'client'] as $view) {
        $this->get($url.'?view='.$view)->assertOk()->assertInertia(fn (Assert $page) => $page->component('delivery/project')->where('view', $view));
    }
    $this->get($url.'?project=2147483647')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('delivery/index')
        ->where('projectId', '2147483647')->where('portfolioPage', null));
    $this->get($url.'?portfolio=timeline')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('delivery/index')->where('portfolioPage', null)->where('projectId', ''));
});
