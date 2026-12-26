<?php

use App\Models\Membership;
use App\Models\User;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Publishing\Actions\PublishPageVersion;
use Modules\Publishing\Models\Locale;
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
        ->component('welcome')->where('homepage', null)->has('entries', 0));
    $this->get('/'.$second.'/services/')->assertOk()->assertInertia(fn ($page) => $page
        ->component('site/interior')->has('entries', 0));
    $titles = ['en' => 'Work should fit people.', 'fr' => 'Le travail à votre mesure.'];
    $this->get('/'.$first.'/')->assertOk()->assertInertia(fn ($page) => $page
        ->component('welcome')->has('entries', 4)->where('entries.0.id', 'home')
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
    $this->get('/fr/')->assertOk()->assertInertia(fn ($page) => $page->has('entries', 0)->where('homepage', null));
    $this->get('/en/services/')->assertOk()->assertInertia(fn ($page) => $page->has('entries', 4)->where('entries.0.published.fr.title', ''));
});
