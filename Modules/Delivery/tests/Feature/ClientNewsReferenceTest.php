<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Sales\ClientAccounts;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Delivery\Models\Project;
use Modules\Delivery\Services\ClientNews;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;

uses(TestCase::class, RefreshDatabase::class);

it('identifies client news by its source row even when different items share a title', function () {
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'News Studio', 'news-studio');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    actingAs($user);
    $base = '/work/news-studio';
    post($base.'/sales/accounts', ['name' => 'Client', 'kind' => 'client', 'status' => 'active'])->assertRedirect()->assertSessionHasNoErrors();
    $account = array_key_first(app(ClientAccounts::class)->names($org->id));
    post($base.'/delivery/desk/projects', ['name' => 'Pilot', 'account_id' => $account, 'manager_id' => $owner->id, 'stage' => 'Develop'])->assertRedirect()->assertSessionHasNoErrors();
    $project = Project::query()->sole();
    $phase = $project->phases()->firstOrFail();
    $gate = DB::table('phase_gates')->insertGetId([
        'organization_id' => $org->id, 'project_id' => $project->id, 'phase_id' => $phase->id,
        'revision' => 1, 'name' => 'Shared title', 'starts' => today(), 'ends' => today()->addWeek(),
        'position' => 1, 'items' => '[]', 'checks' => '[]', 'shared' => true,
        'approval' => true, 'author_id' => $owner->id,
    ]);
    $change = DB::table('delivery_records')->insertGetId([
        'project_id' => $project->id, 'kind' => 'Change', 'title' => 'Shared title',
        'summary' => 'Please review the changed scope.', 'status' => 'Awaiting client',
        'shared' => true, 'revision' => 1, 'data' => '{}', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $post = DB::table('project_client_posts')->insertGetId([
        'project_id' => $project->id, 'author_id' => $owner->id, 'title' => 'Shared title',
        'summary' => 'An update without a file attachment.', 'versions' => '[]', 'publish_at' => now()->subMinute(),
    ]);
    $private = DB::table('delivery_records')->insertGetId([
        'project_id' => $project->id, 'kind' => 'Change', 'title' => 'Private change',
        'status' => 'Awaiting client', 'shared' => false, 'revision' => 1, 'data' => '{}',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    DB::enableQueryLog();
    $news = app(ClientNews::class)->feed($org->id, $project->id);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($news)->toHaveCount(3);
    $byKind = collect($news)->keyBy('kind');
    expect($byKind['Phase agreement']['ref'])->toBe(['type' => 'phase', 'id' => $gate])
        ->and($byKind['Change']['ref'])->toBe(['type' => 'record', 'id' => $change])
        ->and($byKind['Update']['ref'])->toBe(['type' => 'post', 'id' => $post])
        ->and(collect($news)->pluck('ref')->all())->not->toContain(['type' => 'record', 'id' => $private])
        ->and($queries)->toBeLessThan(30);
});
