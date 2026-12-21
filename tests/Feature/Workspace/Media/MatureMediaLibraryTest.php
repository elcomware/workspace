<?php

use App\Contracts\Media\MediaSelections;
use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Delivery\Actions\CreateProject;
use Modules\Media\Actions\CreateFolder;
use Modules\Media\Actions\MoveFolder;
use Modules\Media\Actions\RenameFolder;
use Modules\Media\Actions\RestoreMedia;
use Modules\Media\Actions\TrashFolder;
use Modules\Media\Classes\FolderName;
use Modules\Media\Jobs\GenerateMediaRenditions;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Models\MediaRendition;
use Modules\Media\Services\MediaStorage;

it('syncs declared spaces through MediaSpaces and auto-provisions a project space on CreateProject', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Space Org', 'space-org');
    $member = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();

    $accountId = DB::table('accounts')->insertGetId([
        'organization_id' => $org->id,
        'name' => 'Test Client',
        'kind' => 'client',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    app(MediaSpaces::class)->syncOrganizationSpaces($org->id, $member->id);

    $codes = MediaLibrary::query()->where('organization_id', $org->id)->pluck('code')->all();
    expect($codes)->toContain('website', 'brand', 'shared', 'people', 'finance');

    expect(MediaLibrary::query()->where('code', 'people')->value('restricted_root'))->toBeTrue();
    expect(MediaLibrary::query()->where('code', 'finance')->value('restricted_root'))->toBeTrue();
    expect(MediaLibrary::query()->where('code', 'website')->value('visibility'))->toBe('public-capable');

    $project = app(CreateProject::class)->handle($org, $member, [
        'account_id' => $accountId,
        'contract_id' => null,
        'code' => 'PRJ-99',
        'name' => 'Harbour App',
        'manager_id' => $member->id,
        'status' => 'active',
        'starts' => now()->toDateString(),
        'ends' => now()->addMonth()->toDateString(),
        'currency' => 'XOF',
    ]);

    $projectSpace = MediaLibrary::query()
        ->where('organization_id', $org->id)
        ->where('scope_type', 'project')
        ->where('scope_id', $project->id)
        ->firstOrFail();

    expect(app(MediaSpaces::class)->documentSpace($org->id, $project->id))->toBe($projectSpace->code);
    $this->actingAs($owner)->getJson('/media/tree')->assertOk()->assertJsonFragment(['key' => $projectSpace->code]);
    $site = MediaLibrary::where('organization_id', $org->id)->where('code', 'website')->firstOrFail();
    expect($site->module)->toBe('publishing');
    $this->post("/media/spaces/{$site->id}/archive")->assertNotFound();
    $folders = $projectSpace->folders()->pluck('name')->all();
    expect($folders)->toContain('Briefs', 'Deliverables', 'Client uploads', 'Handover');
});

it('supports nested folder rename, move, cycle rejection, trash, restore, and lazy tree rollups', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Tree Org', 'tree-org');
    $member = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();

    app(MediaSpaces::class)->syncOrganizationSpaces($org->id, $member->id);
    $shared = MediaLibrary::query()->where('organization_id', $org->id)->where('code', 'shared')->firstOrFail();

    $create = app(CreateFolder::class);
    $root = $create->handle($owner, $shared, new FolderName('Campaigns'), null);
    $child = $create->handle($owner, $shared, new FolderName('2026'), $root->id);
    $grandchild = $create->handle($owner, $shared, new FolderName('Banners'), $child->id);

    expect($grandchild->path)->toBe("/{$root->id}/{$child->id}/{$grandchild->id}/");
    expect($grandchild->depth)->toBe(2);

    // Cycle check: cannot move root into its own descendant.
    expect(fn () => app(MoveFolder::class)->handle($owner, $shared, $root, $grandchild->id))
        ->toThrow(ValidationException::class);

    // Rename preserves id & path.
    $renamed = app(RenameFolder::class)->handle($owner, $shared, $child, new FolderName('Year 2026'));
    expect($renamed->name)->toBe('Year 2026')->and($renamed->path)->toBe($child->path);

    // Lazy tree API returns root folders with pagination.
    $this->actingAs($owner)
        ->getJson("/media/tree?library_id={$shared->id}")
        ->assertOk()
        ->assertJsonStructure(['library_id', 'folders', 'breadcrumbs', 'has_more']);

    // Trash & restore subtree.
    app(TrashFolder::class)->handle($owner, $shared, $child);
    expect(MediaFolder::query()->find($grandchild->id)->trashed_at)->not->toBeNull();

    app(RestoreMedia::class)->restoreFolder($owner, MediaFolder::query()->findOrFail($child->id));
    expect(MediaFolder::query()->find($grandchild->id)->trashed_at)->toBeNull();
});

it('uses canonical keys, deduplicates within a space, generates WebP renditions, serves signed ETag responses, and never exposes originals in the grid', function () {
    Storage::fake('local');
    Storage::fake('public');

    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Storage Org', 'storage-org');
    $member = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();

    app(MediaSpaces::class)->syncOrganizationSpaces($org->id, $member->id);
    $website = MediaLibrary::query()->where('organization_id', $org->id)->where('code', 'website')->firstOrFail();
    $folder = $website->folders()->firstOrFail();

    $png = UploadedFile::fake()->image('Brand Hero Shot.png', 800, 500);
    $this->actingAs($owner)->post("/media/{$website->id}/items", [
        'folder_id' => $folder->id,
        'title' => 'Completely Different Display Name',
        'file' => $png,
    ])->assertRedirect();

    $item1 = MediaItem::query()->where('title', 'Completely Different Display Name')->firstOrFail();
    $version1 = DB::table('media_versions')->where('id', $item1->current_version_id)->first();
    $asset1 = DB::table('assets')->where('id', $version1->asset_id)->first();

    // Key is independent of display name & folder name.
    expect($asset1->object_key)->toContain("{$org->id}/website/")
        ->and($asset1->object_key)->not->toContain('Completely')
        ->and($asset1->object_key)->not->toContain($folder->name);

    // Upload identical content in the same space -> deduped cleanly (no duplicate item or asset row)!
    $dupBytes = Storage::disk('local')->get($asset1->object_key);
    $tmp = tempnam(sys_get_temp_dir(), 'dup-');
    file_put_contents($tmp, $dupBytes);
    $dupFile = new UploadedFile($tmp, 'copy.png', 'image/png', null, true);

    $this->actingAs($owner)->post("/media/{$website->id}/items", [
        'folder_id' => $folder->id,
        'title' => 'Second Entry Same Bytes',
        'file' => $dupFile,
    ])->assertRedirect();
    @unlink($tmp);

    expect(MediaItem::query()->where('library_id', $website->id)->count())->toBe(1);
    expect(DB::table('assets')->where('sha256', $asset1->sha256)->count())->toBe(1);

    // Verify 3 WebP renditions generated.
    GenerateMediaRenditions::dispatchSync($version1->id);
    $presets = MediaRendition::query()->where('version_id', $version1->id)->where('job_status', 'ready')->pluck('preset')->all();
    expect($presets)->toContain('thumb_160', 'thumb_320', 'thumb_640');

    // Grid API must return signed thumbs ONLY — never original preview_url / download_url!
    $grid = $this->actingAs($owner)->getJson('/media/items?library_id='.$website->id)->assertOk()->json();
    $row = collect($grid['items'])->firstWhere('id', $item1->id);
    expect($row)->not->toBeNull()
        ->and($row)->not->toHaveKey('preview_url')
        ->and($row)->not->toHaveKey('download_url')
        ->and($row['thumbs'])->toHaveKeys(['160', '320', '640']);

    // Signed rendition streams with ETag and answers 304 Not Modified.
    $thumbUrl = $row['thumbs']['320'];
    $resp = $this->actingAs($owner)->get($thumbUrl)->assertOk()->assertHeader('Content-Type', 'image/webp');
    $etag = $resp->headers->get('ETag');
    expect($etag)->not->toBeNull();
    $this->actingAs($owner)->withHeaders(['If-None-Match' => $etag])->get($thumbUrl)->assertStatus(304);

    // Inspector loads on demand with stored_at metadata.
    $this->actingAs($owner)->getJson("/media/items/{$item1->id}/inspect")
        ->assertOk()
        ->assertJsonPath('stored_at.disk', MediaStorage::PRIVATE_DISK)
        ->assertJsonPath('stored_at.object_key', $asset1->object_key);
});

it('handles chunked resumable uploads through media_upload_parts', function () {
    Storage::fake('local');

    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Chunk Org', 'chunk-org');
    $member = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();

    app(MediaSpaces::class)->syncOrganizationSpaces($org->id, $member->id);
    $shared = MediaLibrary::query()->where('organization_id', $org->id)->where('code', 'shared')->firstOrFail();
    $folder = $shared->folders()->firstOrFail();

    $init = $this->actingAs($owner)->postJson("/media/{$shared->id}/uploads", [
        'folder_id' => $folder->id,
        'client_name' => 'notes.txt',
        'declared_type' => 'text/plain',
        'expected_bytes' => 11,
    ])->assertCreated()->json();

    $uploadId = $init['upload_id'];

    $this->actingAs($owner)->postJson("/media/uploads/{$uploadId}/parts/1", [
        'chunk' => UploadedFile::fake()->createWithContent('p1.bin', 'Hello '),
    ])->assertOk();

    $this->actingAs($owner)->postJson("/media/uploads/{$uploadId}/parts/2", [
        'chunk' => UploadedFile::fake()->createWithContent('p2.bin', 'World'),
    ])->assertOk();

    $this->assertDatabaseCount('media_upload_parts', 2);

    $done = $this->actingAs($owner)->postJson("/media/uploads/{$uploadId}/complete", [
        'title' => 'Chunked Notes',
    ])->assertCreated()->json();

    $item = MediaItem::query()->findOrFail($done['item_id']);
    $version = DB::table('media_versions')->where('id', $item->current_version_id)->first();
    $asset = DB::table('assets')->where('id', $version->asset_id)->first();
    expect(Storage::disk('local')->get($asset->object_key))->toBe('Hello World');
});

it('detects and fixes orphan files with media:doctor', function () {
    Storage::fake('local');
    Storage::fake('public');

    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Doctor Org', 'doctor-org');

    Storage::disk('local')->put("{$org->id}/shared/2026/12/orphan/v1/stray.txt", 'stray');

    $this->artisan("media:doctor --org={$org->id}")->assertFailed();
    $this->artisan("media:doctor --org={$org->id} --fix")->assertSuccessful();
    expect(Storage::disk('local')->exists("{$org->id}/shared/2026/12/orphan/v1/stray.txt"))->toBeFalse();
});

it('serves SVGs safely inline for thumbnails and inspector previews and filters scope=shared', function () {
    Storage::fake('local');
    Storage::fake('public');

    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Svg Org', 'svg-org');
    $member = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();

    app(MediaSpaces::class)->syncOrganizationSpaces($org->id, $member->id);
    $brand = MediaLibrary::query()->where('organization_id', $org->id)->where('code', 'brand')->firstOrFail();
    $folder = $brand->folders()->firstOrFail();

    $svg = UploadedFile::fake()->createWithContent(
        'logo-mark.svg',
        '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><rect width="24" height="24" fill="#d8b16a"/></svg>',
    );

    $this->actingAs($owner)->post("/media/{$brand->id}/items", [
        'folder_id' => $folder->id,
        'title' => 'Brand Mark SVG',
        'file' => $svg,
    ])->assertRedirect();

    $item = MediaItem::query()->where('title', 'Brand Mark SVG')->firstOrFail();

    $grid = $this->actingAs($owner)->getJson("/media/items?library_id={$brand->id}")->assertOk()->json();
    $row = collect($grid['items'])->firstWhere('id', $item->id);
    expect($row)->not->toBeNull()->and($row['thumbs'])->toHaveKey('svg');

    $svgResp = $this->actingAs($owner)->get($row['thumbs']['svg'])
        ->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
    expect((string) $svgResp->headers->get('Content-Disposition'))->toStartWith('inline;');
    expect((string) $svgResp->headers->get('Content-Security-Policy'))->toContain('sandbox');

    $picker = app(MediaSelections::class);
    $file = $picker->resolve($member, 'brand', $item->id);
    expect($file['public_url'])->toBeNull()->and($file['url'])->toBe("/media/items/{$item->id}/preview");
    expect(fn () => $picker->resolve($member, 'website', $item->id))->toThrow(ValidationException::class);
    $picker->sync($member, 'document_version', 42, 'studio', ['logo' => $file['version_id']]);
    $this->getJson("/media/items/{$item->id}/inspect")->assertJsonFragment(['slot' => 'studio:logo']);
    $picker->sync($member, 'document_version', 42, 'studio', []);
    $this->getJson("/media/items/{$item->id}/inspect")->assertJsonMissing(['slot' => 'studio:logo']);

    // Both display modes must narrow the query before paging and computing facets.
    $website = MediaLibrary::where('organization_id', $org->id)->where('code', 'website')->firstOrFail();
    $other = $brand->folders()->where('id', '!=', $folder->id)->firstOrFail();
    foreach ([$website->folders()->firstOrFail(), $other] as $dest) {
        $this->post("/media/{$dest->library_id}/items", [
            'title' => 'Other '.$dest->id, 'folder_id' => $dest->id,
            'file' => UploadedFile::fake()->createWithContent('note.txt', 'Test file '.$dest->id),
        ])->assertSessionHasNoErrors();
    }
    foreach (['' => 3, "&library_id={$website->id}" => 1, "&library_id={$brand->id}" => 2, "&library_id={$brand->id}&folder_id={$folder->id}" => 1] as $params => $count) {
        $gridIds = collect($this->getJson('/media/items?scope=browse'.$params)->assertOk()->json('items'))->pluck('id')->sort()->values()->all();
        $list = $this->getJson('/media/items?scope=browse&view=list'.$params)->assertOk()->assertJsonPath('serverState.total', $count);
        expect(collect($list->json('rows'))->pluck('id')->sort()->values()->all())->toBe($gridIds);
    }

    // Inspector preview marks SVG as renderable image.
    $this->actingAs($owner)->getJson("/media/items/{$item->id}/inspect")
        ->assertOk()
        ->assertJsonPath('is_image', true);

    // Share the item -> appears in scope=shared and increments shared_count in /media/tree.
    $this->actingAs($owner)->post("/media/items/{$item->id}/share")->assertRedirect();

    $this->actingAs($owner)->getJson('/media/tree')
        ->assertOk()
        ->assertJsonPath('shared_count', 1);

    $sharedGrid = $this->actingAs($owner)->getJson('/media/items?scope=shared')->assertOk()->json();
    expect(collect($sharedGrid['items'])->pluck('id')->all())->toBe([$item->id]);
});

it('enforces team membership, quotas, empty folder deletion and archival', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Space team', 'space-team');
    $viewer = User::factory()->create();
    $id = DB::table('memberships')->insertGetId(['organization_id' => $org->id, 'user_id' => $viewer->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    $data = ['organization_id' => $org->id, 'title' => 'Studio', 'visibility' => 'private', 'icon' => 'board', 'quota' => 1, 'members' => [['id' => $id, 'role' => 'viewer']]];
    $this->actingAs($owner)->post('/media/spaces', $data)->assertSessionHasNoErrors();
    $space = MediaLibrary::where('title', 'Studio')->sole();
    expect(fn () => $space->checkCapacity(1048577))->toThrow(ValidationException::class);
    $url = "/media/spaces/{$space->id}";
    $folders = "/media/{$space->id}/folders";
    $this->actingAs($viewer)->getJson($url)->assertOk()->assertJsonFragment(['role' => 'viewer']);
    $this->post($folders, ['name' => 'Campaign'])->assertNotFound();
    $this->post("$url/archive")->assertNotFound();
    $data['members'][0]['role'] = 'contributor';
    $this->actingAs($owner)->patch($url, $data)->assertSessionHasNoErrors();
    $this->actingAs($viewer)->post($folders, ['name' => 'Campaign'])->assertSessionHasNoErrors();
    $parent = $space->folders()->sole();
    $this->post($folders, ['name' => 'Campaign'])->assertSessionHasErrors('name');
    $this->post($folders, ['name' => 'Design', 'parent_id' => $parent->id])->assertSessionHasNoErrors();
    $this->delete("$folders/{$parent->id}")->assertSessionHasErrors('folder');
    $child = $space->folders()->where('parent_id', $parent->id)->sole();
    $this->delete("$folders/{$child->id}")->assertSessionHasNoErrors();
    expect($child->refresh()->trashed_at)->not->toBeNull();
    $this->actingAs($owner)->post("$url/archive")->assertSessionHasNoErrors();
    $this->getJson($url)->assertNotFound();
    expect($space->refresh()->archived_at)->not->toBeNull();
});
