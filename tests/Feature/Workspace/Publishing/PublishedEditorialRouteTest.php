<?php

use App\Contracts\Publishing\PublishedEntry;
use App\Models\Membership;
use App\Models\User;
use App\Support\PublicEditorialRoute;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Publishing\Actions\SaveCmsEntry;
use Modules\Publishing\Actions\SaveMenuBuilder;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\Site;

it('publishes actual localized editorial routes, menus and discovery metadata and removes them on unpublish', function (): void {
    config(['app.url' => 'https://public.example.test', 'inertia.ssr.enabled' => false]);
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Elcomware', 'elcomware-studio', 'XOF');
    $member = Membership::query()->where('organization_id', $org->id)->sole();
    $this->artisan('workspace:prepare-public-site', ['membership' => $member->id, '--apply-setup' => true])->assertSuccessful();
    $site = Site::query()->where('organization_id', $org->id)->sole();
    $copy = [
        'en' => ['title' => 'Editorial route fixture', 'summary' => 'Published English', 'body' => 'English detail'],
        'fr' => ['title' => 'Publication localisée', 'summary' => 'Français publié', 'body' => 'Détail français'],
        'image' => 'studio', 'service' => 'technology', 'icon' => 'book',
    ];
    $save = app(SaveCmsEntry::class);
    $page = $save->handle($org, $member, null, 'article', $copy, 'publish');
    $fr = Locale::query()->where('organization_id', $org->id)->where('tag', 'fr')->sole();
    $frenchRoute = $page->routes()->where('locale_id', $fr->id)->sole();
    $frenchRoute->update(['path' => '/journal/publication-localisee']);

    $node = ['id' => 'new-article', 'label' => ['en' => 'New publication', 'fr' => 'Nouvelle publication'], 'desc' => [], 'icon' => 'book', 'href' => 'page:'.$page->id, 'hidden' => false, 'columns' => []];
    app(SaveMenuBuilder::class)->publish($org, $member, $site, ['header' => [$node], 'footer' => [], 'tagline' => [], 'cta' => ['id' => 'cta', 'label' => ['en' => 'Contact', 'fr' => 'Contact'], 'desc' => [], 'icon' => 'messages', 'href' => '/contact/', 'hidden' => true]]);

    $this->get('/en/insights/editorial-route-fixture/')->assertOk()
        ->assertSee('https://public.example.test/en/insights/editorial-route-fixture/', false)
        ->assertSee('<link rel="alternate" hreflang="fr" href="https://public.example.test/fr/insights/publication-localisee/">', false)
        ->assertInertia(fn ($view) => $view->component('site/interior')->where('editorialDetail.published.en.title', 'Editorial route fixture')->where('menus.header.0.href', '/en/insights/editorial-route-fixture/'));
    $this->get('/fr/insights/publication-localisee/')->assertOk()
        ->assertInertia(fn ($view) => $view->where('editorialDetail.published.fr.title', 'Publication localisée')->where('menus.header.0.href', '/fr/insights/publication-localisee/'));
    $this->get('/en/journal/editorial-route-fixture/')->assertRedirect('/en/insights/editorial-route-fixture/')->assertStatus(301);
    $this->get('/fr/insights/editorial-route-fixture/')->assertNotFound();
    $this->get('/sitemap.xml')->assertOk()->assertSee('/en/insights/editorial-route-fixture/')->assertSee('/fr/insights/publication-localisee/')->assertDontSee('/fr/insights/editorial-route-fixture/');

    PageVersion::query()->where('route_id', $frenchRoute->id)->where('status', 'published')->update(['status' => 'archived']);
    $this->get('/fr/insights/publication-localisee/')->assertNotFound()->assertSee('<meta name="robots" content="noindex">', false);
    $this->get('/en/insights/editorial-route-fixture/')->assertOk()->assertDontSee('hreflang="fr"', false);
    $this->get('/sitemap.xml')->assertOk()->assertDontSee('/fr/insights/publication-localisee/')->assertSee('/en/insights/editorial-route-fixture/');
});

it('keeps canonical route collisions and reserved tool routes out of the editorial lookup', function (): void {
    $title = ['en' => ['title' => 'First title'], 'fr' => ['title' => 'Titre']];
    $one = new PublishedEntry('one', 'article', '2026-12-26', $title, paths: ['en' => 'journal/shared', 'fr' => 'insights/premier']);
    $two = new PublishedEntry('two', 'article', '2026-12-26', $title, paths: ['en' => 'insights/shared']);
    $reserved = new PublishedEntry('reserved', 'work', '2026-12-26', $title, paths: ['en' => 'work/workspace-editor']);
    $index = PublicEditorialRoute::index([$one, $two, $reserved]);
    expect(PublicEditorialRoute::find($index, 'en', 'insights/shared'))->toBeNull()
        ->and(PublicEditorialRoute::availablePaths($one, $index))->toBe(['fr' => 'insights/premier'])
        ->and(PublicEditorialRoute::availablePaths($two, $index))->toBe([])
        ->and(PublicEditorialRoute::availablePaths($reserved, $index))->toBe([]);
});
