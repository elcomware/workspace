<?php

use App\Models\Membership;
use App\Models\User;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Publishing\Actions\PublishPageVersion;
use Modules\Publishing\Actions\SaveCmsEntry;
use Modules\Publishing\Models\Locale;
use Modules\Publishing\Models\Page;
use Modules\Publishing\Models\PageVersion;
use Modules\Publishing\Models\Site;
use Modules\Publishing\Models\SiteLocale;

it('keeps the authored home and service copy visible only in the published language until its counterpart is published', function (string $first, string $second): void {
    config(['app.public_site_organization' => 'elcomware-studio', 'inertia.ssr.enabled' => false]);
    $this->withoutVite();
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Elcomware', 'elcomware-studio', 'XOF');
    $member = Membership::query()->where('organization_id', $org->id)->sole();
    $this->artisan('workspace:prepare-public-site', ['membership' => $member->id, '--apply-setup' => true])->assertSuccessful();
    $site = Site::query()->where('organization_id', $org->id)->sole();
    $this->artisan('workspace:import-public-review-drafts', [
        'membership' => $member->id, 'site' => $site->id, '--apply-drafts' => true,
        '--manifest-sha' => '2770f54d6f56df70958b8dbce37d918e78ce81bc5c23d525ba44a85a1566257c',
    ])->assertSuccessful();

    $publish = function (string $language) use ($org, $member): void {
        $locale = Locale::query()->where('organization_id', $org->id)->where('tag', $language)->sole();
        $drafts = PageVersion::query()->where('organization_id', $org->id)->whereHas('route', fn ($route) => $route->where('locale_id', $locale->id))->orderBy('id')->get();
        expect($drafts)->toHaveCount(4);
        foreach ($drafts as $draft) {
            app(PublishPageVersion::class)->handle($org, $member, $draft);
        }
    };
    $publish($first);
    $this->get('/'.$second.'/')->assertOk()->assertInertia(fn ($page) => $page
        ->component('welcome')->where('homepage', null)->where('editorialState.home', 'unavailable')->has('entries', 0))
        ->assertSee('noindex');
    $this->get('/'.$second.'/services/')->assertOk()->assertInertia(fn ($page) => $page
        ->component('site/interior')->has('entries', 0));
    $titles = ['en' => 'Work should fit people.', 'fr' => 'Le travail à votre mesure.'];
    $this->get('/'.$first.'/')->assertOk()->assertInertia(fn ($page) => $page
        ->component('welcome')->where('editorialState.home', 'published')->has('entries', 4)->where('entries.0.id', 'home')
        ->where('entries.0.published.'.$first.'.title', $titles[$first])
        ->where('entries.1.id', 'identity')->where('entries.2.id', 'technology')->where('entries.3.id', 'environment')
        ->has('homepage.blocks', 6)->where('homepage.blocks.0.section', 'hero')
        ->where('homepage.blocks.5.section', 'journal'));
    $this->getJson('/api/public')->assertOk()->assertJsonCount(4, 'entries');
    $publish($second);
    foreach ([$first, $second] as $language) {
        $this->get('/'.$language.'/')->assertOk()->assertInertia(fn ($page) => $page
            ->component('welcome')->has('entries', 4)->where('entries.0.id', 'home')
            ->where('entries.0.published.'.$language.'.title', $titles[$language])
            ->where('entries.1.id', 'identity')->where('entries.2.id', 'technology')->where('entries.3.id', 'environment')
            ->has('homepage.blocks', 6)->where('homepage.blocks.0.section', 'hero')
            ->where('homepage.blocks.5.section', 'journal'));
    }
})->with([['en', 'fr'], ['fr', 'en']]);

it('excludes disabled locale publications from the public content feed and all locale projections', function (): void {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Elcomware', 'elcomware-studio', 'XOF');
    $member = Membership::query()->where('organization_id', $org->id)->sole();
    $this->artisan('workspace:prepare-public-site', ['membership' => $member->id, '--apply-setup' => true])->assertSuccessful();
    $site = Site::query()->where('organization_id', $org->id)->sole();
    $this->artisan('workspace:import-public-review-drafts', [
        'membership' => $member->id, 'site' => $site->id, '--apply-drafts' => true,
        '--manifest-sha' => '2770f54d6f56df70958b8dbce37d918e78ce81bc5c23d525ba44a85a1566257c',
    ])->assertSuccessful();
    foreach (PageVersion::query()->where('organization_id', $org->id)->orderBy('id')->get() as $draft) {
        app(PublishPageVersion::class)->handle($org, $member, $draft);
    }
    $fr = Locale::query()->where('organization_id', $org->id)->where('tag', 'fr')->sole();
    SiteLocale::query()->where('site_id', $site->id)->where('locale_id', $fr->id)->update(['enabled' => false]);
    $this->getJson('/api/public')->assertOk()->assertJsonCount(4, 'entries')->assertJsonPath('entries.0.published.fr.title', '');
    $this->get('/fr/services/')->assertOk()->assertInertia(fn ($page) => $page->has('entries', 0));
    $this->get('/fr/')->assertOk()->assertInertia(fn ($page) => $page->has('entries', 0)->where('homepage', null)->where('editorialState.home', 'unavailable'))->assertSee('noindex');
    $this->get('/en/services/')->assertOk()->assertInertia(fn ($page) => $page->has('entries', 4)->where('entries.0.published.fr.title', ''));
    $this->get('/sitemap.xml')->assertOk()->assertSee('/en/</loc>', false)->assertDontSee('/fr/</loc>', false);
    $en = Locale::query()->where('organization_id', $org->id)->where('tag', 'en')->sole();
    $home = PageVersion::query()->where('organization_id', $org->id)->whereHas('route', fn ($route) => $route->where('locale_id', $en->id)->where('path', '/'))->where('status', 'published')->sole();
    $home->update(['status' => 'draft']);
    $this->get('/en/')->assertOk()->assertInertia(fn ($page) => $page->where('homepage', null)->where('editorialState.home', 'unavailable'))->assertSee('noindex');
    $this->get('/sitemap.xml')->assertOk()->assertDontSee('/en/</loc>', false);
});

it('keeps the story publication authoritative in both languages including withdrawal', function (): void {
    config(['app.url' => 'https://public.example.test', 'inertia.ssr.enabled' => false]);
    $this->withoutVite();
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Elcomware', 'elcomware-studio', 'XOF');
    $member = Membership::query()->where('organization_id', $org->id)->sole();
    $this->artisan('workspace:prepare-public-site', ['membership' => $member->id, '--apply-setup' => true])->assertSuccessful();
    $copy = [
        'en' => ['title' => 'Actual English story', 'summary' => 'English summary', 'body' => 'English content'],
        'fr' => ['title' => 'Histoire française réelle', 'summary' => 'Résumé français', 'body' => 'Contenu français'],
        'image' => 'studio', 'service' => 'unsure', 'icon' => 'book',
    ];
    $save = app(SaveCmsEntry::class);
    $story = $save->handle($org, $member, null, 'story', $copy, 'publish');
    foreach (['en', 'fr'] as $locale) {
        $this->get('/'.$locale.'/about/')->assertOk()->assertInertia(fn ($page) => $page->where('editorialState.story', 'published')->where('entries.0.published.'.$locale.'.title', $copy[$locale]['title']));
    }
    $save->handle($org, $member, $story, 'story', $copy, 'hide');
    foreach (['en', 'fr'] as $locale) {
        $this->get('/'.$locale.'/about/')->assertOk()->assertInertia(fn ($page) => $page->where('editorialState.story', 'unavailable')->has('entries', 0))->assertSee('noindex');
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/'.$locale.'/about/</loc>', false);
    }
});

it('publishes service promotion copy per language without exposing draft edits', function (): void {
    config(['app.public_site_organization' => 'elcomware-studio', 'inertia.ssr.enabled' => false]);
    $this->withoutVite();
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Elcomware', 'elcomware-studio', 'XOF');
    $member = Membership::query()->where('organization_id', $org->id)->sole();
    $this->artisan('workspace:prepare-public-site', ['membership' => $member->id, '--apply-setup' => true])->assertSuccessful();
    $site = Site::query()->where('organization_id', $org->id)->sole();
    $this->artisan('workspace:import-public-review-drafts', [
        'membership' => $member->id, 'site' => $site->id, '--apply-drafts' => true,
        '--manifest-sha' => '2770f54d6f56df70958b8dbce37d918e78ce81bc5c23d525ba44a85a1566257c',
    ])->assertSuccessful();
    $service = Page::query()->where('organization_id', $org->id)->whereHas('routes', fn ($q) => $q->where('path', '/services/identity'))->sole();
    $copy = [
        'en' => ['title' => 'Identity', 'summary' => 'Brand systems', 'body' => '', 'promotionAction' => 'Explore our work', 'promotionHeadline' => 'Authored heading', 'promotionDescription' => 'Authored introduction', 'promotionExample' => 'Example heading', 'promotionCaption' => 'Reviewed example'],
        'fr' => ['title' => 'Identité', 'summary' => 'Identité de marque', 'body' => '', 'promotionAction' => 'Découvrir', 'promotionHeadline' => 'Titre validé', 'promotionDescription' => 'Résumé validé', 'promotionExample' => '', 'promotionCaption' => ''],
        'image' => 'identity', 'service' => 'identity', 'icon' => 'palette',
    ];
    $endpoint = '/work/'.$org->slug.'/publishing/entries/'.$service->id;
    $this->actingAs($owner)->put($endpoint, ['content' => $copy, 'action' => 'publish'])->assertRedirect()->assertSessionHasNoErrors();
    $this->getJson('/api/public')->assertOk()->assertJsonPath('entries.0.published.en.promotionHeadline', 'Authored heading')->assertJsonPath('entries.0.published.fr.promotionAction', 'Découvrir')->assertJsonPath('entries.0.published.fr.promotionExample', '');
    $copy['en']['promotionHeadline'] = 'Unpublished change';
    $this->put($endpoint, ['content' => $copy, 'action' => 'draft'])->assertRedirect()->assertSessionHasNoErrors();
    $this->getJson('/api/public')->assertOk()->assertJsonPath('entries.0.published.en.promotionHeadline', 'Authored heading')->assertJsonMissing(['promotionHeadline' => 'Unpublished change']);
    $this->put($endpoint, ['content' => $copy, 'action' => 'publish'])->assertRedirect()->assertSessionHasNoErrors();
    $this->getJson('/api/public')->assertOk()->assertJsonPath('entries.0.published.en.promotionHeadline', 'Unpublished change');
});
