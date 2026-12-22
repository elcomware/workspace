<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Documents\Models\Document;
use Modules\Documents\Services\DocumentsDashboardData;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(TestCase::class, RefreshDatabase::class);

it('resolves an authorized project media space once per Studio load without sharing values across tenants or requests', function () {
    $owner = User::factory()->create();
    $staff = User::factory()->create();
    $provision = app(OrganizationProvisioning::class);
    $org = $provision->bootstrap($owner, 'Studio Media', 'studio-media');
    $other = $provision->bootstrap($owner, 'Other Studio Media', 'other-studio-media');
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
    $otherActor = Membership::query()->where('organization_id', $other->id)->where('user_id', $owner->id)->sole();
    $editor = $provision->addMember($org, $staff, 'Staff editor', 'cms_editor', $actor);

    $account = DB::table('accounts')->insertGetId([
        'organization_id' => $org->id, 'name' => 'Synthetic studio client',
        'kind' => 'organization', 'status' => 'active',
    ]);
    $project = DB::table('projects')->insertGetId([
        'organization_id' => $org->id, 'account_id' => $account, 'manager_id' => $actor->id,
        'code' => 'STUDIO-MEDIA', 'name' => 'Synthetic media project',
        'status' => 'active', 'starts' => '2026-12-22', 'currency' => 'XOF',
    ]);
    $library = static fn (Membership $member, string $code): int => DB::table('media_libraries')->insertGetId([
        'organization_id' => $member->organization_id, 'owner_id' => $member->id,
        'code' => $code, 'title' => $code, 'classification' => 'restricted',
        'scope_type' => 'project', 'scope_id' => $project,
    ]);
    $wrongTenant = $library($otherActor, 'unrelated-tenant-space');
    $rightTenant = $library($actor, 'current-project-space');
    $draw = static fn (Membership $member, string $title, ?int $projectId): Document => Document::query()->create([
        'organization_id' => $member->organization_id, 'owner_id' => $member->id,
        'project_id' => $projectId, 'kind' => 'letter', 'title' => $title, 'status' => 'draft',
    ]);
    foreach (range(1, 19) as $number) {
        $draw($actor, 'Synthetic draft '.$number, $project);
    }
    $staffDraft = $draw($editor, 'Only this staff draft', $project);
    $sharedDraft = $draw($actor, 'Shared space fallback', null);
    $draw($otherActor, 'Different organization', null);

    $service = app(DocumentsDashboardData::class);
    $load = static function () use ($service, $org, $actor): array {
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $props = $service->forOrganization($org, $actor);
            $lookups = array_filter(DB::getQueryLog(), static fn (array $entry): bool => str_contains($entry['query'], 'from "media_libraries"')
                && str_contains($entry['query'], '"scope_id"') && str_contains($entry['query'], '"scope_type"'));

            return [$props, count($lookups)];
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    };

    [$first, $count] = $load();
    expect($count)->toBe(1);
    expect($first['records'])->toHaveCount(21);
    $spaces = array_column($first['records'], 'mediaSpace', 'id');
    expect($spaces[(string) $sharedDraft->id])->toBe('shared');
    expect($spaces[(string) $staffDraft->id])->toBe('current-project-space');
    expect(array_count_values($spaces))->toBe(['shared' => 1, 'current-project-space' => 20]);
    expect($spaces)->not->toContain('unrelated-tenant-space');

    actingAs($staff);
    get("/work/{$org->slug}/documents")->assertOk()->assertInertia(fn ($page) => $page
        ->has('records', 1)->where('records.0.id', (string) $staffDraft->id)
        ->where('records.0.mediaSpace', 'current-project-space'));
    get("/work/{$other->slug}/documents")->assertNotFound();

    DB::table('media_libraries')->where('id', $rightTenant)->update(['archived_at' => now()]);
    [$second, $secondCount] = $load();
    expect($secondCount)->toBe(1);
    $secondSpaces = array_column($second['records'], 'mediaSpace', 'id');
    expect($secondSpaces[(string) $staffDraft->id])->toBe('project-unavailable');
    expect($secondSpaces)->not->toContain('unrelated-tenant-space');
    expect(DB::table('media_libraries')->where('id', $wrongTenant)->value('archived_at'))->toBeNull();
});
