<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Publishing\Actions\CreateLocale;
use Modules\Publishing\Actions\CreateSite;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageRoute;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\SiteLocale;
use Modules\Publishing\Queries\CmsScreenData;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('links only direct enabled published CMS locales to the correct renderer', function () {
    $owner = User::factory()->create();
    $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Synthetic Site', 'cms-link-proof');
    $member = Membership::query()->where('organization_id', $org->id)->firstOrFail();
    $locale = static fn (string $tag) => app(CreateLocale::class)->handle($org, $member, [
        'tag' => $tag, 'direction' => 'ltr', 'currency' => 'XOF', 'timezone' => 'Africa/Lome',
        'decimal_mark' => '.', 'group_mark' => ',', 'precision_digits' => 0,
        'date_pattern' => 'd MMM yyyy', 'percent_pattern' => '#%',
    ]);
    $en = $locale('en-GB');
    $fr = $locale('fr-TG');
    $site = app(CreateSite::class)->handle($org, $member, [
        'hostname' => 'cms-link-proof.example.test', 'default_locale_id' => $en->id, 'name' => $org->name,
    ]);
    $frEnabled = SiteLocale::query()->create([
        'organization_id' => $org->id, 'site_id' => $site->id, 'locale_id' => $fr->id, 'enabled' => true,
    ]);
    $create = static function (string $kind, string $template, string $path, string $frStatus) use ($org, $member, $site, $en, $fr): Page {
        $page = Page::query()->create([
            'organization_id' => $org->id, 'site_id' => $site->id, 'kind' => $kind, 'internal_name' => $kind,
            'template' => $template, 'author_id' => $member->id,
        ]);
        foreach ([[$en, 'published'], [$fr, $frStatus]] as [$locale, $status]) {
            $route = PageRoute::query()->create([
                'organization_id' => $org->id, 'site_id' => $site->id, 'page_id' => $page->id,
                'locale_id' => $locale->id, 'path' => $path,
            ]);
            PageVersion::query()->create([
                'organization_id' => $org->id, 'route_id' => $route->id, 'revision' => 1, 'status' => $status,
                'title' => 'Proof '.$locale->tag, 'description' => 'Proof summary', 'fields' => ['body' => 'Proof body'],
                'published_at' => $status === 'published' ? now() : null, 'author_id' => $member->id,
            ]);
        }

        return $page;
    };
    $home = $create('landing', 'front', '/', 'published');
    $story = $create('story', 'custom', '/story', 'draft');
    $article = $create('article', 'custom', '/articles/brand-guide', 'published');

    config(['app.public_site_organization' => $org->slug]);
    $result = app(CmsScreenData::class)->forOrganization($org, $member);
    $urls = (array) $result['urls'];
    expect($urls[(string) $home->id])->toBe(['en' => '/en/', 'fr' => '/fr/'])
        ->and($urls[(string) $story->id])->toBe(['en' => '/en/about/'])
        ->and($urls[(string) $article->id])->toBe(['en' => '/en/insights/brand-guide/', 'fr' => '/fr/insights/brand-guide/'])
        ->and($result['proofHome'])->toBe(['en' => '/en/', 'fr' => '/fr/']);

    $frEnabled->update(['enabled' => false]);
    $result = app(CmsScreenData::class)->forOrganization($org, $member);
    $urls = (array) $result['urls'];
    expect($urls[(string) $home->id])->toBe(['en' => '/en/'])
        ->and($urls[(string) $article->id])->toBe(['en' => '/en/insights/brand-guide/'])
        ->and($result['proofHome'])->toBe(['en' => '/en/']);

    // Another organisation's CMS must not point to Elcomware's branded frontend.
    config(['app.public_site_organization' => 'unrelated-tenant']);
    $result = app(CmsScreenData::class)->forOrganization($org, $member);
    $urls = (array) $result['urls'];
    expect($urls[(string) $home->id])->toBe(['en' => '/site/cms-link-proof/en-GB/'])
        ->and($urls[(string) $story->id])->toBe(['en' => '/site/cms-link-proof/en-GB/story'])
        ->and($result['proofHome'])->toBe([]);

    // Generic route URLs omit a site id; do not advertise an ambiguous same-tenant path.
    $second = app(CreateSite::class)->handle($org, $member, [
        'hostname' => 'second-cms-link-proof.example.test', 'default_locale_id' => $en->id, 'name' => 'Second site',
    ]);
    $secondPage = Page::query()->create([
        'organization_id' => $org->id, 'site_id' => $second->id, 'kind' => 'landing', 'internal_name' => 'Second homepage',
        'template' => 'front', 'author_id' => $member->id,
    ]);
    $secondRoute = PageRoute::query()->create([
        'organization_id' => $org->id, 'site_id' => $second->id, 'page_id' => $secondPage->id,
        'locale_id' => $en->id, 'path' => '/',
    ]);
    PageVersion::query()->create([
        'organization_id' => $org->id, 'route_id' => $secondRoute->id, 'revision' => 1, 'status' => 'published',
        'title' => 'Different page', 'description' => 'Proof summary', 'published_at' => now(), 'author_id' => $member->id,
    ]);
    $result = app(CmsScreenData::class)->forOrganization($org, $member);
    expect(((array) $result['urls'])[(string) $home->id])->toBe([]);
    config(['app.public_site_organization' => $org->slug]);
    $result = app(CmsScreenData::class)->forOrganization($org, $member);
    expect(((array) $result['urls'])[(string) $home->id])->toBe(['en' => '/en/']);

    // Draft-only native locale still has a private proof destination, never a View live URL.
    $frEnabled->update(['enabled' => true]);
    PageVersion::query()->whereIn('route_id', PageRoute::query()->where('page_id', $home->id)->where('locale_id', $fr->id)->select('id'))->update(['status' => 'draft', 'published_at' => null]);
    $result = app(CmsScreenData::class)->forOrganization($org, $member);
    expect(((array) $result['urls'])[(string) $home->id])->toBe(['en' => '/en/'])
        ->and($result['proofHome'])->toBe(['en' => '/en/', 'fr' => '/fr/']);
});
