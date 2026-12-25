<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Publishing\Actions\CreateLocale;
use Modules\Publishing\Actions\CreatePageWithDraft;
use Modules\Publishing\Actions\CreateSite;
use Modules\Publishing\Actions\PublishPageVersion;
use Modules\Publishing\Actions\SyncSiteLocale;

it('offers only direct enabled home publications from the selected organisation with exact public addresses', function () {
    config(['app.public_site_organization' => 'locale-map']);
    $owner = User::factory()->create(['locale' => 'fr-TG']);
    $organization = app(BootstrapOrganization::class)->handle($owner, 'Locale Map', 'locale-map');
    $actor = $organization->memberships()->sole();
    $makeLocale = function (string $tag, string $label) use ($organization, $actor) {
        $locale = app(CreateLocale::class)->handle($organization, $actor, [
            'tag' => $tag,
            'direction' => str_starts_with($tag, 'ar') ? 'rtl' : 'ltr',
            'currency' => 'XOF',
            'timezone' => 'Africa/Lome',
            'decimal_mark' => '.',
            'group_mark' => ',',
            'precision_digits' => 0,
            'date_pattern' => 'd M Y',
            'percent_pattern' => '#%',
        ]);
        $locale->forceFill(['label' => $label])->save();

        return $locale;
    };
    $locales = [];
    foreach ([
        'en-GB' => 'English', 'fr-TG' => 'Français', 'ar-EG' => 'العربية',
        'pt-BR' => 'Português', 'es-ES' => 'Español', 'de-DE' => 'Deutsch',
        'it-IT' => 'Italiano', 'nl-NL' => 'Nederlands',
    ] as $tag => $label) {
        $locales[$tag] = $makeLocale($tag, $label);
    }
    $site = app(CreateSite::class)->handle($organization, $actor, [
        'hostname' => 'locale-map.example.com',
        'default_locale_id' => $locales['fr-TG']->id,
        'name' => 'Locale map website',
    ]);

    $makeHome = function (int $siteId, int $localeId, string $tag, bool $publish) use ($organization, $actor) {
        $version = app(CreatePageWithDraft::class)->handle($organization, $actor, [
            'site_id' => $siteId,
            'locale_id' => $localeId,
            'kind' => 'page',
            'internal_name' => 'Home '.$tag,
            'template' => 'home',
            'path' => '/',
            'title' => 'Home '.$tag,
            'starter_body' => 'Synthetic home publication.',
        ]);
        if ($publish) {
            app(PublishPageVersion::class)->handle($organization, $actor, $version);
        }
    };
    foreach ($locales as $tag => $locale) {
        app(SyncSiteLocale::class)->handle($organization, $actor, $site, $locale->id, true);
        if ($tag !== 'nl-NL') {
            $makeHome($site->id, $locale->id, $tag, $tag !== 'it-IT');
        }
    }
    app(SyncSiteLocale::class)->handle($organization, $actor, $site, $locales['de-DE']->id, false);

    $hrefs = [
        'fr-TG' => '/fr/',
        'en-GB' => '/en/',
        'ar-EG' => '/site/locale-map/ar-EG',
        'pt-BR' => '/site/locale-map/pt-BR',
        'es-ES' => '/site/locale-map/es-ES',
    ];
    $expected = [];
    foreach ($hrefs as $tag => $href) {
        $expected[] = ['tag' => $tag, 'label' => $locales[$tag]->getAttribute('label'), 'href' => $href];
    }
    $base = '/work/locale-map/integrations?view=ecosystem';
    $this->actingAs($owner)->get($base)->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('ecosystem.websiteLocales', $expected));
    foreach ($hrefs as $tag => $href) {
        $response = $this->get($href)->assertOk();
        if (! in_array($tag, ['en-GB', 'fr-TG'], true)) {
            $response->assertInertia(fn (AssertableInertia $page) => $page
                ->component('publishing/public-page')
                ->where('locale.tag', $tag)
                ->where('usedFallback', false));
        }
    }
    expect($owner->fresh()->locale)->toBe('fr-TG');
    $this->get($base.'&tab=journey')->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->missing('ecosystem.websiteLocales'));

    // A second enabled home for the same locale on another site makes the
    // generic URL ambiguous: no link should point to that uncertain address.
    $second = app(CreateSite::class)->handle($organization, $actor, [
        'hostname' => 'another-map.example.com',
        'default_locale_id' => $locales['ar-EG']->id,
        'name' => 'Another map website',
    ]);
    $makeHome($second->id, $locales['ar-EG']->id, 'ar-EG', true);
    $this->get($base)->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('ecosystem.websiteLocales', array_values(array_filter($expected, static fn (array $choice): bool => $choice['tag'] !== 'ar-EG'))));

    // Disabling a previously public canonical language removes its choice.
    app(SyncSiteLocale::class)->handle($organization, $actor, $site, $locales['en-GB']->id, false);
    $this->get($base)->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('ecosystem.websiteLocales', array_values(array_filter($expected, static fn (array $choice): bool => ! in_array($choice['tag'], ['en-GB', 'ar-EG'], true)))));

    $other = User::factory()->create();
    app(BootstrapOrganization::class)->handle($other, 'Unrelated studio', 'unrelated-studio');
    $this->actingAs($other)->get('/work/unrelated-studio/integrations?view=ecosystem')->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('ecosystem.websiteLocales', []));
    $this->get($base)->assertNotFound();
});
