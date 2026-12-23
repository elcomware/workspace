<?php

use App\Models\Membership;
use App\Models\Organization;
use Database\Seeders\WorkspaceDemoSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('keeps real templates and detail finder records on their actual routes rather than the portfolio landing', function (): void {
    $this->travelTo(now()->setDate(2026, 6, 10));
    app(WorkspaceDemoSeeder::class)->run();
    $org = Organization::query()->where('slug', 'elcomware-studio')->firstOrFail();
    $project = DB::table('projects')->where('organization_id', $org->id)->orderBy('id')->first();
    expect($project)->not->toBeNull();
    $manager = Membership::query()->findOrFail($project->manager_id);
    $id = (string) $project->id;
    $record = DB::table('delivery_records')->insertGetId([
        'project_id' => $project->id, 'kind' => 'Risk', 'title' => 'Synthetic Tall Beacon Risk',
        'status' => 'Open', 'revision' => 1, 'data' => '{"probability":99,"impact":99}',
    ]);
    $template = DB::table('delivery_templates')->insertGetId([
        'organization_id' => $org->id, 'name' => 'Synthetic On-Demand Template', 'settings' => '{}',
    ]);
    $url = '/work/'.$org->slug.'/delivery';
    $containsTemplate = static fn ($choices): bool => collect($choices)->contains(
        static fn ($choice): bool => (int) $choice['id'] === $template && $choice['name'] === 'Synthetic On-Demand Template',
    );
    $manager->user->forceFill(['email_verified_at' => now()])->save();
    $this->actingAs($manager->user);
    DB::flushQueryLog();
    DB::enableQueryLog();
    try {
        $landing = $this->get($url);
        $queries = array_column(DB::getQueryLog(), 'query');
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
    $landing->assertOk()->assertInertia(fn (Assert $page) => $page->component('delivery/index')
        ->where('portfolioPage.ids.0', $id)->where('canManage', true)
        ->where('performance.'.$id.'.topRisk.title', 'Synthetic Tall Beacon Risk'));
    // Browser selects Wizard by URLSearchParams.has('new'), including empty value.
    $this->get($url.'?new=')->assertOk()->assertInertia(fn (Assert $page) => $page->component('delivery/index')
        ->where('canManage', true)->where('templates', $containsTemplate));
    $this->get($url.'?project='.$id.'&tab=settings')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('projectId', $id)->where('templates', $containsTemplate)
        ->where('performance.'.$id.'.links', fn ($links): bool => collect($links)->contains(
            static fn ($link): bool => (int) $link['id'] === $record && $link['title'] === 'Synthetic Tall Beacon Risk',
        )));
    $this->getJson($url.'/record-finder?q='.rawurlencode('Tall Beacon'))->assertOk()
        ->assertJsonFragment(['href' => $url.'?project='.$id.'&tab=registers&kind=Risk&record='.$record]);

    // Only the landing should avoid both reads. Ground-truth open-risk query stays.
    expect(array_filter($queries, static fn (string $sql): bool => str_contains($sql, 'from "delivery_templates"')))->toBe([]);
    expect(array_filter($queries, static fn (string $sql): bool => str_contains($sql, 'from "delivery_records"')
        && str_contains($sql, 'order by "title"')))->toBe([]);
});
