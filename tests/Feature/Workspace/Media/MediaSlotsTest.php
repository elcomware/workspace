<?php

use App\Contracts\Media\MediaSlots;
use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Media\Actions\MoveMediaItems;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Services\BrandWebsiteLibrary;
use Modules\Media\Services\LibraryIngest;
use Modules\Media\Services\PublicCopies;
use Modules\Media\Services\SlotAssignments;

/** @return array{0: User, 1: Organization, 2: Membership} */
function mediaSiteOrg(string $slug = 'slot-org'): array
{
    Storage::fake('local');
    Storage::fake('public');
    Cache::flush();
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Slot Org', $slug);
    $member = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
    app(MediaSpaces::class)->syncOrganizationSpaces($org->id, $member->id);
    config(['app.public_site_organization' => $slug]);

    return [$owner, $org, $member];
}

function mediaTinyWebp(int $width = 1300, int $height = 700): string
{
    $img = imagecreatetruecolor($width, $height);
    ob_start();
    imagewebp($img, null, 60);

    return (string) ob_get_clean();
}

function mediaSeedAssets(): string
{
    $dir = sys_get_temp_dir().'/media-assets-'.bin2hex(random_bytes(4));
    foreach (['brand/svg', 'website/images', 'website/video', 'website/downloads/en', 'website/downloads/fr', 'website/downloads/ar'] as $sub) {
        File::ensureDirectoryExists($dir.'/'.$sub);
    }
    file_put_contents($dir.'/brand/svg/elcomware_logo_horizontal_color_dark_text.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><title>dark</title></svg>');
    file_put_contents($dir.'/brand/svg/elcomware_logo_horizontal_color_white_text.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><title>white</title></svg>');
    file_put_contents($dir.'/website/images/studio-1536.webp', mediaTinyWebp());
    file_put_contents($dir.'/website/video/elcomware.mp4', 'mp4-bytes');
    foreach (['en', 'fr', 'ar'] as $locale) {
        file_put_contents($dir."/website/downloads/{$locale}/letterhead-{$locale}.docx", "letterhead {$locale}");
    }

    return $dir;
}

it('never gives restricted, client or project spaces a public copy', function () {
    [$owner, $org, $member] = mediaSiteOrg();
    $people = MediaLibrary::query()->where('organization_id', $org->id)->where('code', 'people')->firstOrFail();
    $ingest = app(LibraryIngest::class);
    $item = $ingest->file($org, $people, 'Policies', $member, 'Leave policy', 'leave.pdf', '%PDF-1.4 test')['item'];

    expect(fn () => app(PublicCopies::class)->publish($item))->toThrow(RuntimeException::class);
    $this->actingAs($owner)->postJson("/media/items/{$item->id}/publish")->assertStatus(422);
    expect(Storage::disk('public')->allFiles())->toBe([])
        ->and(DB::table('media_public_copies')->count())->toBe(0);

    // Even a hand-made public file in a private space is a leak that the doctor finds and removes.
    Storage::disk('public')->put("media/{$org->id}/people/01XYZ/original.pdf", 'leak');
    $this->artisan("media:doctor --org={$org->id}")->assertFailed();
    $this->artisan("media:doctor --org={$org->id} --fix");
    expect(Storage::disk('public')->exists("media/{$org->id}/people/01XYZ/original.pdf"))->toBeFalse();

    // A slot can only be filled from a publishable space.
    $client = MediaLibrary::query()->where('organization_id', $org->id)->where('code', 'shared')->firstOrFail();
    $shared = $ingest->file($org, $client, 'General', $member, 'Logo', 'logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')['item'];
    expect(fn () => app(SlotAssignments::class)->assign($owner, $shared, 'brand.logo.horizontal'))->toThrow(ValidationException::class);
});

it('removes public copies on unpublish and trash', function () {
    [$owner, $org, $member] = mediaSiteOrg();
    $brand = MediaLibrary::query()->where('organization_id', $org->id)->where('code', 'brand')->firstOrFail();
    $item = app(LibraryIngest::class)->file($org, $brand, 'Logos/Colour', $member, 'Mark', 'mark.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')['item'];
    $copies = app(PublicCopies::class);

    $paths = $copies->publish($item);
    expect(Storage::disk('public')->exists($paths['original']))->toBeTrue()
        ->and($paths['original'])->toStartWith("media/{$org->id}/brand/");

    $this->actingAs($owner)->postJson("/media/items/{$item->id}/publish", ['withdraw' => true])->assertRedirect();
    expect(Storage::disk('public')->exists($paths['original']))->toBeFalse()
        ->and(DB::table('media_public_copies')->count())->toBe(0);

    $copies->publish($item);
    $item->forceFill(['trashed_at' => now(), 'status' => 'trashed'])->save();
    expect(DB::table('media_public_copies')->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);

});

it('resolves slots, falls back to static chrome when unassigned and follows publish and unpublish', function () {
    [$owner, $org, $member] = mediaSiteOrg();
    $slots = app(MediaSlots::class);

    expect($slots->resolve($org->id, 'brand.logo.horizontal')?->url)->toBe('/brand/logo.svg')
        ->and($slots->resolve($org->id, 'site.image.studio'))->toBeNull();

    $brand = MediaLibrary::query()->where('organization_id', $org->id)->where('code', 'brand')->firstOrFail();
    $item = app(LibraryIngest::class)->file($org, $brand, 'Logos/Colour', $member, 'Logo', 'logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')['item'];
    expect(fn () => app(SlotAssignments::class)->assign($owner, $item, 'brand.logo.horizontal'))->toThrow(ValidationException::class);

    app(PublicCopies::class)->publish($item);
    $this->actingAs($owner)->post("/media/items/{$item->id}/slots", ['slot_key' => 'brand.logo.horizontal'])->assertRedirect();
    $resolved = $slots->resolve($org->id, 'brand.logo.horizontal');
    expect($resolved?->url)->toContain("/media/{$org->id}/brand/")->and($resolved?->url)->not->toBe('/brand/logo.svg');

    // Wrong kind for the slot is refused.
    expect(fn () => app(SlotAssignments::class)->assign($owner, $item, 'site.film.home'))->toThrow(ValidationException::class);

    app(PublicCopies::class)->withdraw($item);
    expect($slots->resolve($org->id, 'brand.logo.horizontal')?->url)->toBe('/brand/logo.svg');
});

it('seeds the brand and website library once, publishes it, fills the default slots and adds nothing the second time', function () {
    [, $org, $member] = mediaSiteOrg();
    $assets = mediaSeedAssets();
    $library = app(BrandWebsiteLibrary::class);

    $first = $library->seed($org, $member, $assets);
    expect($first['created'])->toBeGreaterThan(5)->and($first['slots'])->toBeGreaterThan(5);
    $counts = fn (): array => [
        DB::table('media_items')->count(), DB::table('assets')->count(), DB::table('media_versions')->count(),
        DB::table('media_folders')->count(), DB::table('media_public_copies')->count(), DB::table('media_slot_assignments')->count(),
        count(Storage::disk('local')->allFiles()), count(Storage::disk('public')->allFiles()),
    ];
    $before = $counts();

    $second = $library->seed($org, $member, $assets);
    expect($counts())->toBe($before)
        ->and($second['created'])->toBe(0)->and($second['versioned'])->toBe(0)->and($second['published'])->toBe(0);

    $slots = app(MediaSlots::class);
    expect($slots->resolve($org->id, 'brand.logo.horizontal.inverse')?->url)->toContain('/brand/')
        ->and($slots->resolve($org->id, 'site.image.studio')?->variants)->toHaveKey('640')
        ->and($slots->resolve($org->id, 'site.film.home')?->type)->toBe('video/mp4');

    // Nothing of the website or brand space sits outside media/{org}/{space}/{ulid}/{preset}.{ext}.
    foreach (Storage::disk('public')->allFiles() as $file) {
        expect($file)->toMatch('#^media/\d+/(brand|website)/[0-9A-Z]{26}/[a-z0-9_]+\.[a-z0-9]+$#');
    }
    expect(MediaItem::query()->whereHas('versions')->count())->toBeGreaterThan(0);
    File::deleteDirectory($assets);
});

it('resolves downloads per locale and serves them under their real file name', function () {
    [, $org, $member] = mediaSiteOrg();
    $assets = mediaSeedAssets();
    app(BrandWebsiteLibrary::class)->seed($org, $member, $assets);
    $slots = app(MediaSlots::class);

    $urls = [];
    foreach (['en', 'fr', 'ar'] as $locale) {
        $slot = $slots->resolve($org->id, "site.download.letterhead.{$locale}");
        expect($slot)->not->toBeNull()->and($slot?->name)->toBe("letterhead-{$locale}.docx");
        $urls[] = $slot?->url;
    }
    expect(array_unique($urls))->toHaveCount(3);

    $response = $this->get('/media/slot/site.download.letterhead.fr')->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('letterhead-fr.docx');
    $this->get('/media/slot/site.download.letterhead.xx')->assertNotFound();

    // The batch reaches every page as a shared prop, once per request.
    $page = $this->get('/en/')->viewData('page');
    expect($page['props']['mediaSlots'])->toHaveKey('site.download.letterhead.en')
        ->and($page['props']['mediaSlots']['site.download.letterhead.fr']['name'])->toBe('letterhead-fr.docx');
    File::deleteDirectory($assets);
});

it('lists unassigned required slots in the doctor and assigns defaults with --fix', function () {
    [, $org, $member] = mediaSiteOrg();
    $assets = mediaSeedAssets();
    app(BrandWebsiteLibrary::class)->seed($org, $member, $assets);
    DB::table('media_slot_assignments')->where('slot_key', 'brand.logo.horizontal')->delete();
    app(MediaSlots::class)->forget($org->id);

    $this->artisan("media:doctor --org={$org->id}")->assertFailed();
    $this->artisan("media:doctor --org={$org->id} --fix");
    expect(DB::table('media_slot_assignments')->where('slot_key', 'brand.logo.horizontal')->count())->toBe(1);
    File::deleteDirectory($assets);
});

it('keeps event history and withdraws all public versions when moving into a private space', function () {
    [$owner,$org,$member] = mediaSiteOrg();
    $brand = MediaLibrary::where('organization_id', $org->id)->where('code', 'brand')->firstOrFail();
    $folder = MediaLibrary::where('organization_id', $org->id)->where('code', 'shared')->firstOrFail()->folders()->firstOrFail();
    $item = app(LibraryIngest::class)->file($org, $brand, 'Logos', $member, 'Mark', 'mark.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')['item'];
    $paths = app(PublicCopies::class)->publish($item);
    $move = app(MoveMediaItems::class);
    $move->handle($owner, [$item->id], $brand->folders()->where('id', '!=', $item->folder_id)->firstOrFail());
    $event = DB::table('media_events')->where('item_id', $item->id)->latest('id')->first();
    expect($move->handle($owner, [$item->id], $folder))->toBe(1)
        ->and($item->refresh()->library_id)->toBe($folder->library_id)
        ->and(DB::table('media_events')->where('id', $event->id)->value('item_id'))->toBe($item->id)
        ->and(DB::table('media_public_copies')->where('item_id', $item->id)->exists())->toBeFalse()
        ->and(Storage::disk('public')->exists($paths['original']))->toBeFalse();
});
