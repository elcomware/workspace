<?php

use App\Support\PublicSiteRoutes;
use App\Support\PublicSiteTranslations;

it('exposes the private local CV tool in both public route families and the locale catalogue', function () {
    foreach (['en', 'fr'] as $locale) {
        $this->get('/'.$locale.'/cv/')->assertOk()
            ->assertSee('rel="canonical"', false)
            ->assertInertia(fn ($page) => $page->component('site/cv')->where('lang', $locale));
        expect(PublicSiteTranslations::forLocale($locale))->toHaveKey('CV designer');
    }
    expect(PublicSiteRoutes::knownBriefSource('cv'))->toBe('cv');
});

it('covers every literal CV interface label in both public dictionaries', function () {
    $source = file_get_contents(resource_path('js/pages/site/cv.tsx'));
    preg_match_all(<<<'REGEX'
/\bt\(\s*(['"])((?:\\.|(?!\1).)*?)\1\s*,?\s*\)/s
REGEX, $source, $matches, PREG_SET_ORDER);
    $keys = array_values(array_unique(array_column($matches, 2)));
    expect($keys)->not->toBeEmpty();
    foreach (['en', 'fr'] as $locale) {
        expect(array_diff($keys, array_keys(PublicSiteTranslations::forLocale($locale))))->toBe([]);
    }
    expect($source)->not->toContain('localStorage', 'sessionStorage', 'fetch(', 'axios.', 'router.post', 'FormData');
});
