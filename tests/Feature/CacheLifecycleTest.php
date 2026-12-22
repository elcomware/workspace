<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Jurisdictions\JurisdictionPacks;
use App\Contracts\Media\MediaSlots;
use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\PeopleDirectory;
use App\Support\PublicSiteSlots;
use App\Support\WorkspaceTranslations;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Modules\Jurisdictions\Database\Seeders\JurisdictionPackSeeder;
use Modules\Jurisdictions\Models\JurisdictionPack;
use Modules\Jurisdictions\Services\JurisdictionCache;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Services\LibraryIngest;
use Modules\Media\Services\PublicCopies;
use Modules\Media\Services\SlotAssignments;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    // This test needs real commits, not RefreshDatabase's enclosing transaction.
    expect(DB::connection()->getDriverName())->toBe('sqlite')
        ->and(DB::connection()->getDatabaseName())->toBe(':memory:');
    $this->artisan('migrate', ['--no-interaction' => true])->assertSuccessful();
});

it('invalidates the tenant people directory only after commit and never caches uncommitted values', function () {
    $user = User::factory()->create(['name' => 'Initial']);
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Cache QA', 'cache-qa');
    $other = app(OrganizationProvisioning::class)->bootstrap($user, 'Other cache QA', 'other-cache-qa');
    $member = Membership::query()->where('organization_id', $org->id)->where('user_id', $user->id)->sole();
    $otherMember = Membership::query()->where('organization_id', $other->id)->where('user_id', $user->id)->sole();
    $key = 'org:'.$org->id.':people-directory';
    $otherKey = 'org:'.$other->id.':people-directory';

    expect(PeopleDirectory::for($org->id)[$member->id]['name'])->toBe('Initial')
        ->and(PeopleDirectory::for($other->id)[$otherMember->id]['name'])->toBe('Initial')
        ->and(Cache::has($key))->toBeTrue()
        ->and(Cache::has($otherKey))->toBeTrue();

    DB::enableQueryLog();
    try {
        PeopleDirectory::for($org->id);
        $queryCount = count(DB::getQueryLog());
    } finally {
        DB::disableQueryLog();
    }
    expect($queryCount)->toBe(0);

    DB::beginTransaction();
    $member->update(['status' => 'suspended']);
    expect(Cache::has($key))->toBeTrue()
        ->and(PeopleDirectory::for($org->id))->not->toHaveKey($member->id);
    DB::rollBack();
    expect(Cache::has($key))->toBeTrue()
        ->and(PeopleDirectory::for($org->id))->toHaveKey($member->id);

    Cache::forget($key);
    DB::beginTransaction();
    $member->refresh()->update(['status' => 'suspended']);
    expect(PeopleDirectory::for($org->id))->not->toHaveKey($member->id)
        ->and(Cache::has($key))->toBeFalse();
    DB::rollBack();
    expect(PeopleDirectory::for($org->id))->toHaveKey($member->id);

    DB::transaction(fn () => $member->refresh()->update(['status' => 'suspended']));
    expect(Cache::has($key))->toBeFalse()
        ->and(Cache::has($otherKey))->toBeTrue()
        ->and(PeopleDirectory::for($org->id))->not->toHaveKey($member->id);

    DB::transaction(fn () => $member->refresh()->update(['status' => 'active']));
    PeopleDirectory::for($org->id);
    DB::transaction(fn () => $user->update(['name' => 'Renamed']));
    expect(Cache::has($key))->toBeFalse()
        ->and(Cache::has($otherKey))->toBeFalse()
        ->and(PeopleDirectory::for($org->id)[$member->id]['name'])->toBe('Renamed')
        ->and(PeopleDirectory::for($other->id)[$otherMember->id]['name'])->toBe('Renamed');
});

it('invalidates the configured public site mapping after commit and isolates slug changes', function () {
    config(['app.public_site_organization' => 'cache-site']);
    $key = 'global:public-site-organization:cache-site';
    PublicSiteSlots::all();
    expect(Cache::get($key))->toBe(0);

    $org = DB::transaction(fn () => Organization::create(['name' => 'Cache site', 'slug' => 'cache-site']));
    expect(Cache::has($key))->toBeFalse();
    PublicSiteSlots::all();
    expect(Cache::get($key))->toBe($org->id);

    DB::beginTransaction();
    $org->update(['slug' => 'cache-site-new']);
    PublicSiteSlots::all();
    expect(Cache::get($key))->toBe($org->id);
    DB::rollBack();
    PublicSiteSlots::all();
    expect(Cache::get($key))->toBe($org->id);

    DB::transaction(fn () => $org->refresh()->update(['slug' => 'cache-site-new']));
    expect(Cache::has($key))->toBeFalse();
    PublicSiteSlots::all();
    expect(Cache::get($key))->toBe(0);

    config(['app.public_site_organization' => 'cache-site-new']);
    PublicSiteSlots::all();
    $newKey = 'global:public-site-organization:cache-site-new';
    expect(Cache::get($newKey))->toBe($org->id);
    DB::transaction(fn () => $org->delete());
    expect(Cache::has($newKey))->toBeFalse();
});

it('refreshes tenant media slots only after the assignment commits and bypasses uncommitted cache reads', function () {
    Storage::fake('local');
    Storage::fake('public');
    $user = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Media cache QA', 'media-cache-qa');
    $member = $user->memberships()->where('organization_id', $org->id)->sole();
    app(MediaSpaces::class)->syncOrganizationSpaces($org->id, $member->id);
    $slots = app(MediaSlots::class);
    $key = 'org:'.$org->id.':media-slots:v3';
    $otherKey = 'org:0:media-slots:v3';
    $slot = 'brand.logo.horizontal';
    $brand = MediaLibrary::query()->where('organization_id', $org->id)->where('code', 'brand')->firstOrFail();
    $item = app(LibraryIngest::class)->file($org, $brand, 'Logos', $member, 'Logo', 'logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')['item'];
    app(PublicCopies::class)->publish($item);
    $slots->all(0);
    expect($slots->resolve($org->id, $slot)?->url)->toBe('/brand/logo.svg')
        ->and(Cache::has($key))->toBeTrue()
        ->and(Cache::has($otherKey))->toBeTrue();

    DB::beginTransaction();
    app(SlotAssignments::class)->assign($user, $item, $slot);
    expect(Cache::has($key))->toBeTrue()
        ->and($slots->resolve($org->id, $slot)?->url)->not->toBe('/brand/logo.svg');
    DB::rollBack();
    expect(Cache::has($key))->toBeTrue()
        ->and($slots->resolve($org->id, $slot)?->url)->toBe('/brand/logo.svg');

    DB::transaction(fn () => app(SlotAssignments::class)->assign($user, $item, $slot));
    expect(Cache::has($key))->toBeFalse()
        ->and(Cache::has($otherKey))->toBeTrue();
    expect($slots->resolve($org->id, $slot)?->url)->toContain('/media/'.$org->id.'/');
    DB::transaction(fn () => app(SlotAssignments::class)->release($user, $item, $slot));
    expect(Cache::has($key))->toBeFalse()
        ->and($slots->resolve($org->id, $slot)?->url)->toBe('/brand/logo.svg');
});

it('does not store uncommitted global jurisdiction reference data in the cache', function () {
    $this->seed(JurisdictionPackSeeder::class);
    $packs = app(JurisdictionPacks::class);
    $countryKey = JurisdictionCache::COUNTRIES_KEY;
    $accountKey = JurisdictionCache::accountsKey('TG');
    $togo = fn () => collect($packs->countries())->firstWhere('code', 'TG')?->name;
    expect($togo())->toBe('Togo');
    $accounts = $packs->accounts('TG');
    expect($accounts)->not->toBeEmpty()
        ->and(Cache::has($countryKey))->toBeTrue()
        ->and(Cache::has($accountKey))->toBeTrue();

    DB::beginTransaction();
    JurisdictionPack::query()->where('code', 'TG')->update(['name' => 'Synthetic label']);
    expect($togo())->toBe('Synthetic label');
    DB::rollBack();
    expect($togo())->toBe('Togo');

    DB::transaction(function () {
        JurisdictionPack::query()->where('code', 'TG')->update(['name' => 'Committed synthetic label']);
        DB::afterCommit(static fn () => JurisdictionCache::flush());
    });
    expect(Cache::has($countryKey))->toBeFalse()
        ->and(Cache::has($accountKey))->toBeFalse()
        ->and($togo())->toBe('Committed synthetic label');
    expect($packs->accounts('TG'))->not->toBeEmpty();
});

it('keys cached global translations by file content so changed copy is immediately visible', function () {
    $dir = sys_get_temp_dir().'/workspace-translations-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($dir);
    $original = app()->langPath();
    try {
        app()->useLangPath($dir);
        File::put($dir.'/en.json', '{"Example":"First"}');
        expect(WorkspaceTranslations::forLocale('en'))->toBe(['Example' => 'First']);
        File::put($dir.'/en.json', '{"Example":"Second"}');
        expect(WorkspaceTranslations::forLocale('en'))->toBe(['Example' => 'Second']);
    } finally {
        app()->useLangPath($original);
        File::deleteDirectory($dir);
    }
});
