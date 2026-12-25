<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Catalogue\Actions\CreateOffer;
use Modules\Catalogue\Actions\CreateServiceGroup;
use Modules\Publishing\Actions\CreateBuilderPage;
use Modules\Publishing\Actions\SavePageLayout;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;
use Modules\Publishing\Queries\PageBuilderScreenData;

use function Pest\Laravel\get;

function publicBuilderStudio(): array
{
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Public studio', 'public-studio', 'XOF');
    config(['app.public_site_organization' => $org->slug]);
    $actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();

    foreach (['en-GB', 'fr-TG'] as $tag) {
        $locale = Locale::create([
            'organization_id' => $org->id, 'tag' => $tag, 'direction' => 'ltr', 'currency' => 'XOF',
            'timezone' => 'UTC', 'decimal_mark' => '.', 'group_mark' => ',', 'precision_digits' => 0,
            'date_pattern' => 'YYYY-MM-DD', 'percent_pattern' => '#%',
        ]);
        $site ??= Site::create([
            'organization_id' => $org->id, 'hostname' => 'public-studio.test', 'default_locale_id' => $locale->id,
            'name' => 'Studio', 'contacts' => [], 'social_links' => [],
        ]);
        SiteLocale::create(['organization_id' => $org->id, 'site_id' => $site->id, 'locale_id' => $locale->id, 'enabled' => true]);
    }

    return [$org, $actor];
}

it('serves only visible published builder sections with localized copy and English fallbacks', function () {
    [$org, $actor] = publicBuilderStudio();

    $blocks = [
        ['id' => 'intro', 'kind' => 'feature', 'visible' => true, 'en' => ['title' => 'Launch', 'text' => 'Fallback'], 'fr' => ['title' => 'Lancement'], 'image' => 'kit', 'flipped' => true, 'tone' => 'gold', 'pattern' => 'grid'],
        ['id' => 'hidden', 'kind' => 'text', 'visible' => false, 'en' => ['text' => 'Hidden copy']],
        ['id' => 'file', 'kind' => 'download', 'visible' => true, 'href' => '/downloads/guide-en.pdf', 'en' => ['action' => 'Guide']],
    ];
    $page = app(CreateBuilderPage::class)->handle($org, $actor, 'Teams', 'Équipes', 'teams', $blocks);
    get('/en/page?slug=teams')->assertInertia(fn ($view) => $view->where('article', null));
    $save = app(SavePageLayout::class);
    $save->handle($org, $actor, $page, null, $blocks, true);
    $blocks[0]['en']['text'] = 'Unpublished update';
    $save->handle($org, $actor, $page, null, $blocks, false);

    get('/fr/page/?slug=teams')->assertInertia(fn ($view) => $view
        ->component('site/studio-page')->where('article.title', 'Équipes')->has('article.blocks', 2)
        ->where('article.blocks.0.fr.title', 'Lancement')->where('article.blocks.0.en.text', 'Fallback')
        ->where('article.blocks.0.image', 'kit')->where('article.blocks.0.flipped', true)
        ->where('article.blocks.0.tone', 'gold')->where('article.blocks.0.pattern', 'grid')
        ->where('article.blocks.1.href', '/downloads/guide-en.pdf'));
    get('/en/page/?slug=teams&layout-preview=private')->assertInertia(fn ($view) => $view->where('article.title', 'Teams')->where('article.blocks.0.en.text', 'Fallback'));

    $screen = app(PageBuilderScreenData::class);
    expect($screen->forOrganization($org, $actor)['pages'][0]['publicSlug'])->toBe('teams');
    config(['app.public_site_organization' => 'another-studio']);
    expect($screen->forOrganization($org, $actor)['pages'][0])->not->toHaveKey('publicSlug');
    get('/en/page?slug=teams')->assertInertia(fn ($view) => $view->where('article', null));
});

it('renders the published home order and settings without leaking later drafts or hidden sections', function () {
    [$org, $actor] = publicBuilderStudio();
    $page = app(CreateBuilderPage::class)->handle($org, $actor, 'Start', 'Accueil', 'landing', []);
    $page->update(['template' => 'front', 'kind' => 'landing']);
    get('/en/')->assertInertia(fn ($view) => $view->where('homepage', null));
    $page->routes()->update(['path' => '/']);
    $blocks = [];
    foreach (['journal', 'hero', 'tools', 'services', 'story', 'band'] as $key) {
        $blocks[] = ['id' => $key, 'kind' => 'built-in', 'section' => $key, 'visible' => true];
    }
    foreach (['text', 'feature', 'callout', 'download'] as $kind) {
        $blocks[] = ['id' => $kind, 'kind' => $kind, 'visible' => true, 'anchor' => $kind, 'spacing' => 'compact', 'align' => 'center', 'en' => ['title' => 'Public'], 'fr' => ['title' => 'Publié']];
    }
    $blocks[] = ['id' => 'secret', 'kind' => 'text', 'visible' => false, 'en' => ['text' => 'Hidden']];
    $save = app(SavePageLayout::class);
    $save->handle($org, $actor, $page, null, $blocks, true);
    $blocks[0]['visible'] = false;
    $blocks[1]['en']['title'] = 'INTERNAL-B4W-SYNTHETIC-TARGET';
    $save->handle($org, $actor, $page, null, $blocks, false);
    $screen = app(PageBuilderScreenData::class);
    expect($screen->forOrganization($org, $actor)['pages'][0])
        ->toHaveKey('publicHome', true)->not->toHaveKey('publicSlug');

    foreach (['en', 'fr'] as $language) {
        get('/'.$language.'/?layout-preview=synthetic-preview')
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex">', false)
            ->assertDontSee('INTERNAL-B4W-SYNTHETIC-TARGET')
            ->assertInertia(fn ($view) => $view->component('welcome')
                ->where('homepage.blocks.1.section', 'hero'));
    }

    config(['app.public_site_organization' => 'another-studio']);
    expect($screen->forOrganization($org, $actor)['pages'][0])->not->toHaveKey('publicHome');
    config(['app.public_site_organization' => $org->slug]);

    get('/en/')->assertDontSee('INTERNAL-B4W-SYNTHETIC-TARGET');
    get('/fr/')->assertInertia(fn ($view) => $view->component('welcome')->has('homepage.blocks', 10)
        ->where('homepage.blocks.0.section', 'journal')->where('homepage.blocks.1.section', 'hero')
        ->where('homepage.blocks.6.fr.title', 'Publié')->where('homepage.blocks.6.anchor', 'text')
        ->where('homepage.blocks.7.align', 'center')->where('homepage.blocks.8.spacing', 'compact')
        ->where('homepage.blocks.9.kind', 'download'));
    $save->handle($org, $actor, $page, null, $blocks, true);
    get('/en/')->assertInertia(fn ($view) => $view->has('homepage.blocks', 9)->where('homepage.blocks.0.section', 'hero'));
});

it('limits native homepage preview to the configured tenant first site exact home route and retains internal preview authorization', function () {
    [$org, $actor] = publicBuilderStudio();
    $primary = app(CreateBuilderPage::class)->handle($org, $actor, 'Primary', 'Principal', 'primary', []);
    $primary->update(['template' => 'front', 'kind' => 'landing']);
    $primary->routes()->update(['path' => '/']);
    $locale = Locale::query()->where('organization_id', $org->id)->where('tag', 'en-GB')->firstOrFail();
    $secondarySite = Site::create([
        'organization_id' => $org->id, 'hostname' => 'secondary.test', 'default_locale_id' => $locale->id,
        'name' => 'Secondary site', 'contacts' => [], 'social_links' => [],
    ]);
    SiteLocale::create(['organization_id' => $org->id, 'site_id' => $secondarySite->id, 'locale_id' => $locale->id, 'enabled' => true]);
    $secondary = Page::create([
        'organization_id' => $org->id, 'site_id' => $secondarySite->id, 'kind' => 'landing',
        'internal_name' => 'Secondary home', 'template' => 'front', 'author_id' => $actor->id,
    ]);
    PageRoute::create([
        'organization_id' => $org->id, 'site_id' => $secondarySite->id, 'page_id' => $secondary->id,
        'locale_id' => $locale->id, 'path' => '/',
    ]);
    $rows = collect(app(PageBuilderScreenData::class)->forOrganization($org, $actor)['pages'])->keyBy('id');
    expect($rows[(string) $primary->id])->toHaveKey('publicHome', true)
        ->and($rows[(string) $secondary->id])->not->toHaveKey('publicHome');
    $path = '/work/'.$org->slug.'/publishing/page-builder/pages/'.$primary->id.'/preview';
    get($path)->assertRedirect('/login');
    get($path.'?view=canvas')->assertRedirect('/login');
    $ordinary = User::factory()->create();
    Membership::create(['organization_id' => $org->id, 'user_id' => $ordinary->id, 'status' => 'active']);
    $this->actingAs($ordinary)->get($path)->assertForbidden();
    $this->actingAs($ordinary)->get($path.'?view=canvas')->assertForbidden();
    $this->actingAs($actor->user)->get($path.'?view=canvas&lang=fr')->assertInertia(fn ($view) => $view->component('publishing/public-page')->where('previewCanvas', true)->where('locale.tag', 'fr-TG'));
    $this->actingAs($actor->user)->get($path)->assertInertia(fn ($view) => $view->component('publishing/public-page')->where('previewCanvas', false));
    $other = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Foreign studio', 'foreign-preview', 'XOF');
    $foreignOwner = Membership::query()->where('organization_id', $other->id)->firstOrFail();
    $this->actingAs($foreignOwner->user)->get('/work/'.$other->slug.'/publishing/page-builder/pages/'.$primary->id.'/preview')->assertNotFound();
    $this->actingAs($foreignOwner->user)->get('/work/'.$other->slug.'/publishing/page-builder/pages/'.$primary->id.'/preview?view=canvas')->assertNotFound();
});

it('only advertises the same published and enabled builder page and keeps actual misses out of search', function () {
    [$org, $actor] = publicBuilderStudio();
    config(['app.url' => 'https://official.example.test', 'inertia.ssr.enabled' => false]);
    $blocks = [['id' => 'intro', 'kind' => 'text', 'visible' => true, 'en' => ['text' => 'Published sample'], 'fr' => ['text' => 'Exemple publié']]];
    $page = app(CreateBuilderPage::class)->handle($org, $actor, 'SEO draft fixture', 'Brouillon de test', 'seo-sample', $blocks);
    get('/sitemap.xml')->assertOk()->assertDontSee('seo-sample');
    get('/en/page?slug=seo-sample')->assertNotFound()
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertDontSee('Published sample');
    get('/fr/page?slug=seo-sample&layout-preview=private-token')->assertOk()
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertDontSee('<link rel="canonical"', false)
        ->assertDontSee('Exemple publié');

    app(SavePageLayout::class)->handle($org, $actor, $page, null, $blocks, true);
    get('/sitemap.xml')->assertOk()->assertSee('https://official.example.test/en/page/?slug=seo-sample')->assertSee('https://official.example.test/fr/page/?slug=seo-sample');
    get('/fr/page?slug=seo-sample&campaign=opaque&something=private')->assertOk()
        ->assertSee('<link rel="canonical" href="https://official.example.test/fr/page/?slug=seo-sample">', false)
        ->assertSee('<link rel="alternate" hreflang="en" href="https://official.example.test/en/page/?slug=seo-sample">', false)
        ->assertDontSee('/fr/page/?slug=seo-sample&amp;campaign=', false);
    get('/en/page?slug=seo-sample&layout-preview=private-token')->assertOk()
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertDontSee('<link rel="canonical"', false);

    $english = Locale::where('organization_id', $org->id)->where('tag', 'en-GB')->firstOrFail();
    $englishRoute = $page->routes()->where('locale_id', $english->id)->firstOrFail();
    $englishRoute->versions()->where('status', 'published')->update(['status' => 'archived']);
    get('/sitemap.xml')->assertOk()->assertDontSee('https://official.example.test/en/page/?slug=seo-sample')->assertSee('https://official.example.test/fr/page/?slug=seo-sample');
    get('/fr/page?slug=seo-sample')->assertOk()
        ->assertSee('<link rel="canonical" href="https://official.example.test/fr/page/?slug=seo-sample">', false)
        ->assertDontSee('<link rel="alternate"', false);

    $french = Locale::where('organization_id', $org->id)->where('tag', 'fr-TG')->firstOrFail();
    SiteLocale::where('organization_id', $org->id)->where('locale_id', $french->id)->update(['enabled' => false]);
    get('/fr/page?slug=seo-sample')->assertOk()
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertDontSee('<link rel="canonical"', false);
    get('/sitemap.xml')->assertOk()->assertDontSee('seo-sample');

    config(['app.public_site_organization' => 'another-studio']);
    get('/fr/page?slug=seo-sample')->assertNotFound()
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertDontSee('Exemple publié');
});

it('only permits active published Catalogue codes from the public site tenant in offer callouts', function () {
    [$org, $actor] = publicBuilderStudio();
    $other = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Other studio', 'foreign-cta', 'XOF');
    $otherActor = Membership::query()->where('organization_id', $other->id)->firstOrFail();
    $createOffer = function ($organization, $owner, string $code, bool $active = true, bool $published = true) {
        $group = app(CreateServiceGroup::class)->handle($organization, $owner, [
            'code' => $code, 'name' => $code, 'description' => 'Synthetic group', 'strategy' => 'independent',
        ]);
        $offer = app(CreateOffer::class)->handle($organization, $owner, [
            'group_id' => $group->id, 'code' => $code, 'name' => $code, 'description' => 'Synthetic offer',
            'before_sale' => '', 'after_sale' => '', 'delivery_kind' => 'project',
        ]);
        $offer->forceFill([
            'active' => $active,
            'published_content' => $published ? [
                'service' => 'technology',
                'en' => ['title' => 'Verified offer'],
                'fr' => ['title' => 'Offre vérifiée'],
            ] : null,
        ])->save();

        return $offer;
    };
    $active = $createOffer($org, $actor, 'local_verified');
    $createOffer($org, $actor, 'inactive_offer', active: false);
    $createOffer($org, $actor, 'unpublished_offer', published: false);
    $createOffer($other, $otherActor, 'foreign_offer');

    expect(app(PageBuilderScreenData::class)->forOrganization($org, $actor)['publishedOffers'])->toBe([
        ['code' => 'local-verified', 'en' => 'Verified offer', 'fr' => 'Offre vérifiée'],
    ]);
    expect(app(PageBuilderScreenData::class)->forOrganization($other, $otherActor)['publishedOffers'])->toBe([]);

    $action = app(CreateBuilderPage::class);
    $save = app(SavePageLayout::class);
    $section = [
        'id' => 'catalogue-cta', 'kind' => 'callout', 'visible' => true, 'offerCode' => 'local-verified',
        'en' => ['title' => 'Talk to our team'], 'fr' => ['title' => 'Parlons du projet'],
    ];
    foreach (['foreign-offer', 'inactive-offer', 'unpublished-offer', 'unknown-offer', 'bad?url'] as $code) {
        expect(fn () => $action->handle($org, $actor, 'Rejected', null, 'rejected-cta', [array_replace($section, ['offerCode' => $code])]))
            ->toThrow(ValidationException::class);
    }
    expect(fn () => $action->handle($org, $actor, 'Mixed CTA', null, 'mixed-cta', [array_replace($section, ['href' => 'https://outside.example.test'])]))
        ->toThrow(ValidationException::class);
    expect(fn () => $action->handle($org, $actor, 'Wrong section', null, 'wrong-cta', [array_replace($section, ['kind' => 'text'])]))
        ->toThrow(ValidationException::class);

    $page = $action->handle($org, $actor, 'Offer page', 'Page d’offre', 'offer-cta', [$section]);
    expect(fn () => $save->handle($org, $actor, $page, null, [array_replace($section, ['offerCode' => 'foreign-offer'])], true))
        ->toThrow(ValidationException::class);
    $save->handle($org, $actor, $page, null, [$section], true);

    get('/fr/page?slug=offer-cta')->assertOk()->assertInertia(fn ($view) => $view
        ->where('article.blocks.0.offerCode', 'local-verified')
        ->where('article.blocks.0.href', '')
        ->where('article.blocks.0.fr.title', 'Parlons du projet')
        ->has('entries', 1)
        ->where('entries.0.id', 'local-verified'));
    $active->forceFill(['active' => false])->save();
    get('/fr/page?slug=offer-cta')->assertOk()->assertInertia(fn ($view) => $view
        ->where('article.blocks.0.offerCode', 'local-verified')
        ->has('entries', 0));
    expect(fn () => $save->handle($org, $actor, $page, null, [$section], false))
        ->toThrow(ValidationException::class);
    $save->handle($org, $actor, $page, null, [array_replace($section, ['offerCode' => null])], false);
});

it('does not list a later published alias when an earlier matching route is still a draft', function () {
    [$org, $actor] = publicBuilderStudio();
    config(['app.url' => 'https://official.example.test', 'inertia.ssr.enabled' => false]);
    $blocks = [['id' => 'intro', 'kind' => 'text', 'visible' => true, 'en' => ['text' => 'Alias proof'], 'fr' => ['text' => 'Exemple']]];
    app(CreateBuilderPage::class)->handle($org, $actor, 'Earlier draft', 'Brouillon', 'alias-sample', $blocks);
    $later = app(CreateBuilderPage::class)->handle($org, $actor, 'Later published', 'Publié', 'other-sample', $blocks);
    app(SavePageLayout::class)->handle($org, $actor, $later, null, $blocks, true);
    $english = Locale::where('organization_id', $org->id)->where('tag', 'en-GB')->firstOrFail();
    $later->routes()->where('locale_id', $english->id)->update(['path' => '/page/alias-sample']);
    get('/en/page?slug=alias-sample')->assertNotFound();
    get('/sitemap.xml')->assertOk()->assertDontSee('https://official.example.test/en/page/?slug=alias-sample')
        ->assertSee('https://official.example.test/fr/page/?slug=other-sample');
    config(['app.public_site_organization' => 'missing-tenant']);
    get('/sitemap.xml')->assertOk()->assertDontSee('other-sample')->assertDontSee('alias-sample');
});

it('uses only the published localized privacy policy and exposes only its summary on request', function () {
    [$org, $actor] = publicBuilderStudio();
    config(['app.url' => 'https://official.example.test', 'inertia.ssr.enabled' => false]);
    $blocks = [['id' => 'intro', 'kind' => 'text', 'visible' => true, 'en' => ['text' => 'Published privacy text'], 'fr' => ['text' => 'Texte publié']]];
    $page = app(CreateBuilderPage::class)->handle($org, $actor, 'Privacy policy', 'Politique de confidentialité', 'privacy', $blocks);

    get('/en/privacy/')->assertOk()->assertInertia(fn ($view) => $view->component('site/interior'));
    get('/api/public/privacy/en')->assertOk()->assertDontSee('Privacy policy');
    get('/api/public/privacy/fr')->assertOk()->assertDontSee('Politique de confidentialité');

    app(SavePageLayout::class)->handle($org, $actor, $page, null, $blocks, true, [
        'en' => 'Published privacy summary', 'fr' => 'Résumé publié',
    ]);
    $blocks[0]['en']['text'] = 'PRIVATE UNPUBLISHED POLICY';
    app(SavePageLayout::class)->handle($org, $actor, $page, null, $blocks, false, ['en' => 'PRIVATE UNPUBLISHED SUMMARY']);

    get('/en/privacy/')->assertOk()->assertDontSee('PRIVATE UNPUBLISHED')
        ->assertSee('<link rel="canonical" href="https://official.example.test/en/privacy/">', false)
        ->assertInertia(fn ($view) => $view->component('site/studio-page')->where('article.title', 'Privacy policy')->where('article.description', 'Published privacy summary')->where('article.blocks.0.en.text', 'Published privacy text'));
    get('/fr/privacy/')->assertOk()->assertInertia(fn ($view) => $view->component('site/studio-page')->where('article.title', 'Politique de confidentialité'));
    get('/api/public/privacy/en')->assertOk()->assertHeader('X-Robots-Tag', 'noindex')
        ->assertExactJson(['title' => 'Privacy policy', 'description' => 'Published privacy summary']);
    get('/api/public/privacy/fr')->assertOk()->assertExactJson(['title' => 'Politique de confidentialité', 'description' => 'Résumé publié']);
    get('/en/page?slug=privacy')->assertRedirect('/en/privacy/');
    get('/en/page?slug=privacy&layout-preview=review')->assertOk()->assertInertia(fn ($view) => $view->component('site/studio-page'));
    get('/sitemap.xml')->assertOk()->assertSee('https://official.example.test/en/privacy/')->assertDontSee('slug=privacy');

    config(['app.public_site_organization' => 'another-studio']);
    get('/api/public/privacy/en')->assertOk()->assertDontSee('Published privacy summary');
    get('/en/privacy/')->assertOk()->assertInertia(fn ($view) => $view->component('site/interior'));
});
