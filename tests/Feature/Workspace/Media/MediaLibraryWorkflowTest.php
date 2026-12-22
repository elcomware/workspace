<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;

function createOwnedLibrary(User $owner, string $slug = 'media-org'): array
{
    $org = app(BootstrapOrganization::class)->handle($owner, 'Media Org', $slug);
    $member = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();

    $library = new MediaLibrary;
    $library->forceFill([
        'organization_id' => $org->id,
        'code' => 'brand-'.$org->id,
        'title' => 'Brand Library',
        'classification' => 'publishable',
        'owner_id' => $member->id,
    ])->save();

    $folder = new MediaFolder;
    $folder->forceFill([
        'organization_id' => $org->id,
        'library_id' => $library->id,
        'parent_id' => null,
        'name' => 'Assets',
        'position' => 0,
        'inherit_access' => true,
        'created_by' => $member->id,
    ])->save();

    return [$org, $member, $library, $folder];
}

it('uploads, previews, downloads, tracks usage, bulk shares, and trashes media items', function () {
    Storage::fake('local');

    $owner = User::factory()->create();
    [$org, $member, $library, $folder] = createOwnedLibrary($owner);

    $this->actingAs($owner)
        ->post("/media/{$library->id}/items", [
            'folder_id' => $folder->id,
            'title' => 'Launch Hero Visual',
            'file' => UploadedFile::fake()->image('hero.png', 200, 120),
            'note' => 'Approved hero crop',
        ])
        ->assertRedirect();

    $item = MediaItem::query()->where('title', 'Launch Hero Visual')->firstOrFail();

    DB::table('media_attachments')->insert([
        'organization_id' => $org->id,
        'version_id' => $item->current_version_id,
        'mediable_type' => 'project',
        'mediable_id' => 42,
        'collection' => 'hero_banner',
        'position' => 0,
        'attached_by' => $member->id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($owner)
        ->get('/media?search=Launch&per_page=10')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('media/index')
            ->where('mediaTable.serverState.total', 1)
            ->where('mediaTable.rows.0.title', 'Launch Hero Visual')
            ->where('mediaTable.rows.0.usage_count', 1)
            ->where('mediaTable.rows.0.usages.0.source_type', 'project')
            ->where('mediaTable.rows.0.usages.0.source_id', 42));

    $this->actingAs($owner)
        ->get("/media/items/{$item->id}/preview")
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');

    $download = $this->actingAs($owner)->get("/media/items/{$item->id}/download");
    $download->assertOk();
    expect((string) $download->headers->get('Content-Disposition'))->toContain('attachment');

    $outsider = User::factory()->create();
    $this->actingAs($outsider)->get("/media/items/{$item->id}/preview")->assertNotFound();

    $this->actingAs($owner)
        ->post('/media/items/bulk-share', ['ids' => [$item->id], 'shared' => true])
        ->assertRedirect();

    $this->actingAs($owner)
        ->get('/media?filters[shared][]=Shared')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('mediaTable.serverState.total', 1)
            ->where('mediaTable.rows.0.shared', true));

    $this->actingAs($owner)
        ->delete("/media/items/{$item->id}")
        ->assertRedirect();

    expect($item->fresh()->trashed_at)->not->toBeNull();
});

it('blocks trashing media items with an active legal hold', function () {
    Storage::fake('local');

    $owner = User::factory()->create();
    [$org, $member, $library, $folder] = createOwnedLibrary($owner, 'hold-org');

    $this->actingAs($owner)
        ->post("/media/{$library->id}/items", [
            'folder_id' => $folder->id,
            'title' => 'Held Contract Scan',
            'file' => UploadedFile::fake()->create('contract.pdf', 10, 'application/pdf'),
        ])
        ->assertRedirect();

    $item = MediaItem::query()->where('title', 'Held Contract Scan')->firstOrFail();

    DB::table('media_holds')->insert([
        'organization_id' => $org->id,
        'item_id' => $item->id,
        'reason' => 'Audit retention',
        'placed_by' => $member->id,
        'placed_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($owner)
        ->delete("/media/items/{$item->id}")
        ->assertSessionHasErrors('item');

    expect($item->fresh()->trashed_at)->toBeNull();
});

it('loads Media list usage for the requested page in a single tenant-scoped query', function () {
    Storage::fake('local');

    $owner = User::factory()->create();
    $outsider = User::factory()->create();
    $scopes = [
        [createOwnedLibrary($owner, 'usage-first'), $owner, 'A first attachment', 401],
        [createOwnedLibrary($owner, 'usage-second'), $owner, 'B second attachment', 402],
        [createOwnedLibrary($outsider, 'usage-other'), $outsider, 'C other attachment', 403],
    ];

    foreach ($scopes as [[$org, $member, $library, $folder], $user, $title, $sourceId]) {
        $this->actingAs($user)->post("/media/{$library->id}/items", [
            'folder_id' => $folder->id,
            'title' => $title,
            'file' => UploadedFile::fake()->createWithContent('sample.txt', $title),
        ])->assertRedirect();

        $item = MediaItem::query()->where('library_id', $library->id)->where('title', $title)->firstOrFail();

        DB::table('media_attachments')->insert([
            'organization_id' => $org->id,
            'version_id' => $item->current_version_id,
            'mediable_type' => 'project',
            'mediable_id' => $sourceId,
            'collection' => 'hero_banner',
            'position' => 0,
            'attached_by' => $member->id,
        ]);

        if ($user->is($owner)) {
            foreach (range(1, 10) as $index) {
                MediaItem::query()->forceCreate([
                    'organization_id' => $org->id,
                    'library_id' => $library->id,
                    'folder_id' => $folder->id,
                    'title' => "Draft {$sourceId}-{$index}",
                    'kind' => 'document',
                    'owner_id' => $member->id,
                    'status' => 'draft',
                    'public_id' => (string) Str::uuid(),
                ]);
            }
        }
    }

    $usageQueries = [];
    $listUsageQueries = [];
    foreach ([5, 20] as $pageSize) {
        DB::enableQueryLog();
        DB::flushQueryLog();
        $response = $this->actingAs($owner)->get("/media?per_page={$pageSize}&sort=title&dir=asc");
        $usageQueries[$pageSize] = count(array_filter(
            DB::getQueryLog(),
            static fn (array $entry): bool => str_contains($entry['query'], '"media_usage"'),
        ));
        DB::disableQueryLog();
        DB::flushQueryLog();

        $response->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('media/index')
            ->where('mediaTable.serverState.total', 22)
            ->has('mediaTable.rows', $pageSize)
            ->where('mediaTable.rows.0.title', 'A first attachment')
            ->where('mediaTable.rows.0.usage_count', 1)
            ->where('mediaTable.rows.0.usages.0.source_id', 401)
            ->where('mediaTable.rows.1.title', 'B second attachment')
            ->where('mediaTable.rows.1.usage_count', 1)
            ->where('mediaTable.rows.1.usages.0.source_id', 402)
            ->where('mediaTable.rows.2.usage_count', 0)
            ->where('mediaTable.rows.2.usages', []));

        DB::enableQueryLog();
        DB::flushQueryLog();
        $listResponse = $this->getJson("/media/items?scope=browse&view=list&per_page={$pageSize}&sort=title&dir=asc");
        $listUsageQueries[$pageSize] = count(array_filter(
            DB::getQueryLog(),
            static fn (array $entry): bool => str_contains($entry['query'], '"media_usage"'),
        ));
        DB::disableQueryLog();
        DB::flushQueryLog();

        $listResponse->assertOk()
            ->assertJsonPath('serverState.total', 22)
            ->assertJsonCount($pageSize, 'rows')
            ->assertJsonPath('rows.0.usages.0.source_id', 401)
            ->assertJsonPath('rows.1.usages.0.source_id', 402)
            ->assertJsonPath('rows.2.usages', []);
    }

    expect($usageQueries)->toBe([5 => 1, 20 => 1]);
    expect($listUsageQueries)->toBe([5 => 1, 20 => 1]);
});
