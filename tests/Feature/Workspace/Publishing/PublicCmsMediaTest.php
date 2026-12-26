<?php

use App\Contracts\Media\MediaSelections;
use App\Contracts\Media\MediaSpaces;
use App\Contracts\Media\PublishedWebsiteImages;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Media\Models\MediaLibrary;
use Modules\Media\Services\LibraryIngest;
use Modules\Media\Services\PublicCopies;
use Modules\Publishing\Actions\CreateBuilderPage;
use Modules\Publishing\Actions\SaveCmsEntry;
use Modules\Publishing\Actions\SaveMenuBuilder;
use Modules\Publishing\Actions\SavePageLayout;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Services\PublicImageProjection;

it('projects only the exact currently public website image and removes withdrawn selections', function (): void {
    Storage::fake('local');
    Storage::fake('public');
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Media publication fixture', 'elcomware-studio', 'XOF');
    $member = Membership::query()->where('organization_id', $org->id)->sole();
    app(MediaSpaces::class)->syncOrganizationSpaces($org->id, $member->id);
    $this->artisan('workspace:prepare-public-site', ['membership' => $member->id, '--apply-setup' => true])->assertSuccessful();
    $library = MediaLibrary::where('organization_id', $org->id)->where('code', 'website')->sole();
    $item = app(LibraryIngest::class)->file($org, $library, 'Images', $member, 'Synthetic icon', 'synthetic.svg', '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><rect width="20" height="20"/></svg>')['item'];
    app(PublicCopies::class)->publish($item);
    $image = app(MediaSelections::class)->resolve($member, 'website', $item->id);
    $foreign = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other tenant', 'other-media-tenant', 'XOF');
    expect(app(PublishedWebsiteImages::class)->find($foreign->id, [$image['version_id']]))->toBe([]);
    $projection = app(PublicImageProjection::class);
    $resolved = $projection->resolve($org->id, [$image]);
    expect($projection->reference(array_replace($image, ['asset_id' => $image['asset_id'] + 10000]), $resolved))->toBeNull()
        ->and($projection->reference(array_replace($image, ['url' => '/media/private-preview']), $resolved)['url'])->toBe($image['public_url']);
    $copy = ['en' => ['title' => 'Public image fixture', 'summary' => 'English summary', 'body' => 'English body'],
        'fr' => ['title' => 'Image publique', 'summary' => 'Résumé', 'body' => 'Texte'],
        'image' => 'studio', 'service' => 'technology', 'icon' => 'book', 'cover' => $image, 'og' => $image];
    app(SaveCmsEntry::class)->handle($org, $member, null, 'article', $copy, 'publish');
    $site = Site::query()->where('organization_id', $org->id)->sole();
    $node = ['id' => 'image-link', 'label' => ['en' => 'Images', 'fr' => 'Images'], 'desc' => [], 'icon' => 'book', 'iconMedia' => ['id' => $item->id], 'href' => '/en/resources/', 'hidden' => false, 'columns' => []];
    app(SaveMenuBuilder::class)->publish($org, $member, $site, [
        'header' => [$node], 'footer' => [], 'tagline' => [], 'cta' => ['id' => 'cta', 'label' => ['en' => 'Contact', 'fr' => 'Contact'], 'desc' => [], 'icon' => 'messages', 'href' => '/contact/', 'hidden' => true],
    ]);

    $blocks = [['id' => 'visual', 'kind' => 'feature', 'visible' => true, 'en' => ['title' => 'Image'], 'fr' => ['title' => 'Image'], 'media' => [['id' => $item->id]]]];
    $builder = app(CreateBuilderPage::class)->handle($org, $member, 'Media example', 'Exemple média', 'media-example', $blocks);
    app(SavePageLayout::class)->handle($org, $member, $builder, null, $blocks, true);
    $this->get('/en/page/?slug=media-example')->assertOk()->assertInertia(fn ($view) => $view->where('article.blocks.0.media.0.url', $image['public_url']));

    $this->getJson('/api/public')->assertOk()->assertJsonPath('entries.0.published.cover.url', $image['public_url'])->assertJsonPath('entries.0.published.og.url', $image['public_url']);
    $this->get('/en/insights/public-image-fixture/')->assertOk()->assertInertia(fn ($view) => $view->where('menus.header.0.iconMedia', $image['public_url']));
    app(PublicCopies::class)->withdraw($item);
    $this->get('/fr/page/?slug=media-example')->assertOk()->assertInertia(fn ($view) => $view->has('article.blocks.0.media', 0));
    $this->getJson('/api/public')->assertOk()->assertJsonPath('entries.0.published.cover', null)->assertJsonPath('entries.0.published.og', null);
    $this->get('/en/insights/public-image-fixture/')->assertOk()->assertInertia(fn ($view) => $view->where('editorialDetail.published.cover', null)->where('menus.header.0.iconMedia', null));
});
