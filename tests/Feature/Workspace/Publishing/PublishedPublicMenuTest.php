<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Publishing\Actions\SaveMenuBuilder;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Menu;
use Modules\Publishing\Models\MenuItem;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;
use Modules\Publishing\Services\MenuTree;

function publicMenuNode(string $id, string $en, string $fr, string $href, array $children = [], string $childKey = 'columns', bool $hidden = false): array
{
    return ['id' => $id, 'label' => ['en' => $en, 'fr' => $fr], 'desc' => ['en' => 'Verified menu description', 'fr' => 'Description du menu'], 'icon' => 'link', 'href' => $href, 'hidden' => $hidden, $childKey => $children];
}

it('renders published CMS menus in their locale and order, never draft or default content once published', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Elcomware', 'elcomware-studio', 'XOF');
    $member = Membership::query()->where('organization_id', $org->id)->sole();
    $this->artisan('workspace:prepare-public-site', ['membership' => $member->id, '--apply-setup' => true])->assertSuccessful();
    $site = Site::query()->where('organization_id', $org->id)->sole();
    $this->get('/en/about')->assertInertia(fn (AssertableInertia $p) => $p->where('menus', null));
    $en = Locale::query()->where('organization_id', $org->id)->where('tag', 'en')->sole();
    $page = Page::create(['organization_id' => $org->id, 'site_id' => $site->id, 'kind' => 'page', 'internal_name' => 'Custom guide', 'template' => 'custom', 'author_id' => $member->id]);
    $route = PageRoute::create(['organization_id' => $org->id, 'site_id' => $site->id, 'page_id' => $page->id, 'locale_id' => $en->id, 'path' => '/custom-guide']);
    PageVersion::create(['organization_id' => $org->id, 'route_id' => $route->id, 'revision' => 1, 'title' => 'Published custom guide', 'status' => 'published', 'published_at' => now(), 'author_id' => $member->id]);
    $fr = Locale::query()->where('organization_id', $org->id)->where('tag', 'fr')->sole();
    $frenchRoute = PageRoute::create(['organization_id' => $org->id, 'site_id' => $site->id, 'page_id' => $page->id, 'locale_id' => $fr->id, 'path' => '/guide-personnalise']);
    PageVersion::create(['organization_id' => $org->id, 'route_id' => $frenchRoute->id, 'revision' => 1, 'title' => 'Guide publié', 'status' => 'published', 'published_at' => now(), 'author_id' => $member->id]);

    $menu = [
        'header' => [
            publicMenuNode('guide', 'Our guide', 'Notre guide', 'page:'.$page->id),
            publicMenuNode('services-custom', 'Services edited', 'Services édités', '/services/', [
                publicMenuNode('offer-column', 'Offers', 'Offres', '/pricing/', [publicMenuNode('portal-entry', 'Open portal', 'Espace client', '/portal')], 'links'),
            ]),
            publicMenuNode('hidden-root', 'Private menu', 'Menu masqué', '/work/', [publicMenuNode('hidden-child', 'Hidden child', 'Enfant masqué', '/contact/')], hidden: true),

        ],
        'footer' => [publicMenuNode('footer-journal', 'Read stories', 'Lire les récits', '/insights/')],
        'tagline' => ['en' => 'Published statement', 'fr' => 'Déclaration publiée'],
        'cta' => publicMenuNode('cta-custom', 'Meet our team', 'Rencontrez-nous', '/contact/'),
    ];
    $save = app(SaveMenuBuilder::class);
    $save->publish($org, $member, $site, $menu);
    $this->get('/en/about')->assertInertia(fn (AssertableInertia $p) => $p->where('menus.header.0.en', 'Our guide')->where('menus.header.0.href', '/en/page/?slug=custom-guide')->where('menus.header.1.en', 'Services edited')->where('menus.header.1.columns.0.links.0.href', '/portal')->where('menus.footer.0.en', 'Read stories')->where('menus.tagline.en', 'Published statement')->where('menus.cta.en', 'Meet our team'));
    $this->get('/site/elcomware-studio/en/custom-guide')->assertInertia(fn (AssertableInertia $p) => $p->has('menus.header', 4)->where('menus.header.0.label', 'Our guide')->where('menus.header.3.label', 'Open portal'));
    $this->get('/fr/about')->assertInertia(fn (AssertableInertia $p) => $p->where('menus.header.0.fr', 'Notre guide')->where('menus.header.0.href', '/fr/page/?slug=guide-personnalise')->where('menus.header.1.href', '/fr/services/')->where('menus.header.1.columns.0.fr', 'Offres')->where('menus.cta.href', '/fr/contact/'));
    $draft = $menu;
    $draft['header'][0]['label']['en'] = 'Unpublished draft';
    $draft['header'] = array_reverse($draft['header']);
    $save->saveDraft($org, $member, $site, $draft);
    $this->get('/en/about')->assertInertia(fn (AssertableInertia $p) => $p->where('menus.header.0.en', 'Our guide')->where('menus.header.1.en', 'Services edited')->missing('menu_draft'));
    $save->publish($org, $member, $site, $draft);
    $this->get('/en/about')->assertInertia(fn (AssertableInertia $p) => $p->where('menus.header.0.en', 'Services edited')->where('menus.header.1.en', 'Unpublished draft'));
    $menu['header'] = [];
    $menu['footer'] = [];
    $menu['tagline'] = [];
    $menu['cta']['hidden'] = true;
    $save->publish($org, $member, $site, $menu);
    $this->get('/en/about')->assertInertia(fn (AssertableInertia $p) => $p->where('menus.header', [])->where('menus.footer', [])->where('menus.cta.hidden', true)->where('menus.tagline.en', ''));
});

it('does not expose invalid or unpublished linked targets or published menus for disabled locales', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Elcomware', 'elcomware-studio', 'XOF');
    $member = Membership::query()->where('organization_id', $org->id)->sole();
    $this->artisan('workspace:prepare-public-site', ['membership' => $member->id, '--apply-setup' => true])->assertSuccessful();
    $site = Site::query()->where('organization_id', $org->id)->sole();
    $en = Locale::query()->where('organization_id', $org->id)->where('tag', 'en')->sole();
    $page = Page::create(['organization_id' => $org->id, 'site_id' => $site->id, 'kind' => 'page', 'internal_name' => 'Private draft', 'template' => 'custom', 'author_id' => $member->id]);
    PageRoute::create(['organization_id' => $org->id, 'site_id' => $site->id, 'page_id' => $page->id, 'locale_id' => $en->id, 'path' => '/private-draft/']);
    app(SaveMenuBuilder::class)->publish($org, $member, $site, [
        'header' => [publicMenuNode('draft-only', 'Draft link', 'Brouillon', 'page:'.$page->id), publicMenuNode('external', 'External', 'Externe', 'https://example.test/')],
        'footer' => [], 'tagline' => [], 'cta' => publicMenuNode('cta', 'Contact', 'Contact', '/contact/'),
    ]);
    $header = Menu::query()->where('organization_id', $org->id)->where('locale_id', $en->id)->where('placement', 'header')->sole();
    MenuItem::query()->where('menu_id', $header->id)->where('key', 'external')->update(['external_url' => 'https://user@example.test/']);
    $this->get('/en/about')->assertInertia(fn (AssertableInertia $p) => $p->where('menus.header', []));
    $fr = Locale::query()->where('organization_id', $org->id)->where('tag', 'fr')->sole();
    SiteLocale::query()->where('site_id', $site->id)->where('locale_id', $fr->id)->update(['enabled' => false]);
    $this->get('/fr/about')->assertInertia(fn (AssertableInertia $p) => $p->where('menus.header', [])->where('menus.footer', [])->where('menus.cta.hidden', true));
});

it('keeps independent utility and rail placements published, ordered, localized and intentionally empty', function () {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Elcomware', 'elcomware-studio', 'XOF');
    $member = Membership::query()->where('organization_id', $org->id)->sole();
    $this->artisan('workspace:prepare-public-site', ['membership' => $member->id, '--apply-setup' => true])->assertSuccessful();
    $site = Site::query()->where('organization_id', $org->id)->sole();
    $menu = [
        'header' => [publicMenuNode('head-contact', 'Contact', 'Contact', '/contact/')],
        'footer' => [], 'tagline' => [], 'cta' => publicMenuNode('cta', 'Contact', 'Contact', '/contact/'),
    ];
    $save = app(SaveMenuBuilder::class);
    $save->publish($org, $member, $site, $menu);
    $this->get('/en/about')->assertInertia(fn (AssertableInertia $p) => $p->missing('menus.utility')->missing('menus.rail'));
    $menu['utility'] = [
        publicMenuNode('utility-pricing', 'Compare plans', 'Comparer les offres', '/pricing/'),
        publicMenuNode('utility-contact', 'Write to us', 'Écrivez-nous', '/contact/'),
        publicMenuNode('hidden-utility', 'Hidden utility', 'Lien masqué', '/careers/', hidden: true),
    ];
    $menu['rail'] = [publicMenuNode('rail-services', 'Find a service', 'Trouver un service', '/services/')];
    $save->saveDraft($org, $member, $site, $menu);
    $this->get('/en/about')->assertInertia(fn (AssertableInertia $p) => $p->missing('menus.utility')->missing('menus.rail'));
    $save->publish($org, $member, $site, $menu);
    $this->get('/en/about')->assertInertia(fn (AssertableInertia $p) => $p->has('menus.utility', 2)->where('menus.utility.0.en', 'Compare plans')->where('menus.utility.0.href', '/en/pricing/')->where('menus.utility.1.en', 'Write to us')->where('menus.rail.0.en', 'Find a service')->missing('menus.rail.0.columns'));
    $this->get('/fr/about')->assertInertia(fn (AssertableInertia $p) => $p->where('menus.utility.0.fr', 'Comparer les offres')->where('menus.rail.0.href', '/fr/services/'));
    $this->assertCount(3, app(MenuTree::class)->published($site, $org->slug)['utility']);
    $oldEditor = $menu;
    unset($oldEditor['utility'], $oldEditor['rail']);
    $save->publish($org, $member, $site, $oldEditor);
    $this->get('/en/about')->assertInertia(fn (AssertableInertia $p) => $p->has('menus.utility', 2)->has('menus.rail', 1));
    $invalid = $menu;
    $invalid['utility'][0]['columns'] = [publicMenuNode('not-flat', 'Nested', 'Imbriqué', '/about/')];
    expect(fn () => $save->publish($org, $member, $site, $invalid))->toThrow(ValidationException::class);
    $this->get('/en/about')->assertInertia(fn (AssertableInertia $p) => $p->has('menus.utility', 2));
    $menu['utility'] = [];
    $menu['rail'] = [];
    $save->publish($org, $member, $site, $menu);
    $this->get('/en/about')->assertInertia(fn (AssertableInertia $p) => $p->where('menus.utility', [])->where('menus.rail', [])->has('menus.header', 1));
});
