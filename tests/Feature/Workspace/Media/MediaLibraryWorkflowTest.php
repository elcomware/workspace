<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
