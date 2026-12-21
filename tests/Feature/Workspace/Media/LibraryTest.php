<?php

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Media\Actions\CreateFolder;
use Modules\Media\Classes\FolderName;
use Modules\Media\Models\MediaLibrary;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->artisan('media:demo', ['email' => $this->owner->email])->assertSuccessful();
    $this->library = MediaLibrary::query()->sole();
    $this->url = '/media/'.$this->library->id;
});

it('creates and browses a hierarchy under the active owner', function () {
    $this->get('/media')->assertRedirect('/login');
    $this->actingAs($this->owner)->get('/media')->assertInertia(fn (AssertableInertia $page) => $page->component('media/index')->has('libraries', 1));
    $this->post($this->url.'/folders', ['name' => ' Brand '])->assertRedirect();
    $root = $this->library->folders()->sole();
    expect($root->name)->toBe('Brand')->and($root->created_by)->toBe($this->library->owner_id);
    $this->post($this->url.'/folders', ['name' => 'Photos', 'parent_id' => $root->id])->assertRedirect();
    $this->get($this->url)->assertInertia(fn (AssertableInertia $page) => $page->component('media/show')->where('folders.total', 1)->where('folders.data.0.name', 'Brand'));
    $this->get($this->url.'/'.$root->id)->assertInertia(fn (AssertableInertia $page) => $page->where('parent.name', 'Brand')->where('folders.data.0.name', 'Photos'));
});

it('hides private libraries from another member and rejects a direct action', function () {
    $other = User::factory()->create();
    DB::table('memberships')->insert(['organization_id' => $this->library->organization_id, 'user_id' => $other->id, 'status' => 'active']);
    $this->actingAs($other)->get('/media')->assertInertia(fn (AssertableInertia $page) => $page->has('libraries', 0));
    $this->get($this->url)->assertNotFound();
    $this->post($this->url.'/folders', ['name' => 'Forbidden'])->assertNotFound();
    expect(fn () => app(CreateFolder::class)->handle($other, $this->library, new FolderName('Forbidden'), null))->toThrow(AuthorizationException::class);
    $this->assertDatabaseCount('media_folders', 0);
});

it('removes access immediately on membership suspension', function () {
    DB::table('memberships')->where('id', $this->library->owner_id)->update(['status' => 'suspended']);
    $this->actingAs($this->owner)->get($this->url)->assertNotFound();
    $this->post($this->url.'/folders', ['name' => 'Blocked'])->assertNotFound();
});

it('allows the same name in another parent but rejects duplicates and forged ownership', function () {
    $this->actingAs($this->owner);
    $post = $this->url.'/folders';
    $this->postJson($post, ['name' => 'Photos'])->assertRedirect();
    $this->postJson($post, ['name' => 'PHOTOS'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->postJson($post, ['name' => '../private'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->postJson($post, ['name' => 'A', 'organization_id' => 999])->assertUnprocessable()->assertJsonValidationErrors('organization_id');
    $this->postJson($post, ['name' => 'Photos', 'parent_id' => $this->library->folders()->sole()->id])->assertRedirect();
    $this->assertDatabaseCount('media_folders', 2);
});

it('rejects invalid media library classifications in the database', function () {
    expect(fn () => DB::table('media_libraries')->where('id', $this->library->id)->update(['classification' => 'public']))
        ->toThrow(QueryException::class);
});

it('enforces media quota, retention, and folder checks in PostgreSQL', function () {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('PostgreSQL check constraints are verified on pgsql.');
    }

    expect(fn () => DB::table('media_libraries')->where('id', $this->library->id)->update(['quota_bytes' => 0]))
        ->toThrow(QueryException::class);
    expect(fn () => DB::table('media_libraries')->where('id', $this->library->id)->update(['default_retention_days' => -1]))
        ->toThrow(QueryException::class);

    $folder = [
        'organization_id' => $this->library->organization_id,
        'library_id' => $this->library->id,
        'parent_id' => null,
        'name' => ' ',
        'position' => 0,
        'inherit_access' => true,
        'created_by' => $this->library->owner_id,
    ];

    expect(fn () => DB::table('media_folders')->insert($folder))
        ->toThrow(QueryException::class);

    $folder['name'] = 'Valid name';
    $folder['position'] = -1;

    expect(fn () => DB::table('media_folders')->insert($folder))
        ->toThrow(QueryException::class);

    $folder['position'] = 0;
    $id = DB::table('media_folders')->insertGetId($folder);

    expect(fn () => DB::table('media_folders')->where('id', $id)->update(['parent_id' => $id]))
        ->toThrow(QueryException::class);
});

it('rejects a parent from another library even for the same user', function () {
    $this->artisan('media:demo', ['email' => $this->owner->email])->assertSuccessful();
    $second = MediaLibrary::query()->latest('id')->firstOrFail();
    $this->actingAs($this->owner)->post($this->url.'/folders', ['name' => 'Client'])->assertRedirect();
    $parent = $this->library->folders()->sole();
    $this->get('/media/'.$second->id.'/'.$parent->id)->assertNotFound();
    $this->post('/media/'.$second->id.'/folders', ['name' => 'Private', 'parent_id' => $parent->id])->assertNotFound();
    $this->assertDatabaseCount('media_folders', 1);
});

it('preserves an owner account until their membership is resolved', function () {
    $this->actingAs($this->owner)->from(route('profile.edit'))
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasErrors('password');
    $this->assertAuthenticatedAs($this->owner);
    $this->assertDatabaseCount('media_libraries', 1);
});

it('pages siblings in creation order and never returns private identifiers', function () {
    $action = app(CreateFolder::class);
    foreach (range(1, 25) as $i) {
        $action->handle($this->owner, $this->library, new FolderName('Album '.$i), null);
    }

    $this->actingAs($this->owner)->get($this->url.'?page=2')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('folders.data', 1)->where('folders.data.0.name', 'Album 25')
        ->missing('folders.data.0.created_by')->missing('library.owner_id'));
});
