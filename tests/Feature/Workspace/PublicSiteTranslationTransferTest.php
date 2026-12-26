<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Support\PublicSiteTranslations;
use App\Support\WorkspaceTranslations;
use Illuminate\Http\Request;

it('uses the explicit public route language and sends only its public interface catalogue', function () {
    $headers = [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(Request::create('/fr/')),
        'Accept-Language' => 'en-GB',
    ];
    $public = $this->get('/fr/', $headers)->assertOk()
        ->assertJsonPath('props.locale', 'fr')
        ->assertJsonPath('props.lang', 'fr')
        ->assertJsonPath('props.translations.Dark theme', 'Thème sombre')
        ->assertJsonPath('props.translations.Built for how you work', 'Pensé pour votre métier')
        ->assertJsonPath('props.translations.Free tools & templates', 'Outils et modèles gratuits')
        ->assertJsonPath('props.translations.Workflow planner', 'Planificateur de processus')
        ->assertJsonPath('props.translations.Central Library', 'Bibliothèque centrale')
        ->assertJsonPath('props.translations.Project request', 'Demande de projet')
        ->assertJsonPath('props.translations.Email', 'Courriel')
        ->assertJsonPath('props.translations.After handover', 'Après livraison')
        ->assertJsonPath('props.translations.Quote needed', 'Sur devis')
        ->assertJsonPath('props.translations.Saving…', 'Enregistrement…')
        ->assertJsonPath('props.translations.Service planner', 'Sélection de services')
        ->assertJsonPath('props.translations.Clarify our identity', 'Définir notre identité')
        ->assertJsonPath('props.translations.Book publishing', 'Édition de livres')
        ->assertJsonPath('props.translations.Getting started', 'Prise en main')
        ->assertJsonPath('props.translations.Mission', 'Mission')
        ->assertJsonPath('props.translations.Helping people', 'Aider chacun à')
        ->assertJsonPath('props.translations.View :role and apply', 'Voir le poste :role et postuler')
        ->assertJsonPath('props.translations.Privacy & cookies', 'Confidentialité et cookies')
        ->assertJsonPath('props.translations.Reviewed purchase terms', 'Conditions validées')
        ->assertJsonPath('props.translations.Review purchase terms', 'Voir les conditions')
        ->assertJsonMissingPath('props.translations.Accept order')
        ->assertJsonMissingPath('props.translations.Trial balance');
    expect($public->json('props.translations'))->toHaveCount(773)->not->toHaveKey('Payment is unavailable. No charge will be made.')
        ->and($public->json('props.translations')['Review the exact price and conditions before accepting an order.'])->toBe('Vérifiez le prix et les conditions avant d’accepter la commande.')
        ->and($public->json('props.translations')['Attach this plan to my brief'])->toBe('Joindre ce plan à ma demande')
        ->and($public->json('props.translations')['Please shorten your answers.'])->toBe('Raccourcissez vos réponses.');
    $key = collect($public->json('onceProps', []))->search(fn ($meta) => $meta['prop'] === 'translations');
    expect($key)->toBeString()->toStartWith('public-site-ui:fr:');
    $loaded = $headers + ['X-Inertia-Except-Once-Props' => $key];
    $this->get('/fr/contact/', $loaded)->assertOk()->assertJsonMissingPath('props.translations');

    $english = $this->get('/en/', $loaded)->assertOk()
        ->assertJsonPath('props.locale', 'en')
        ->assertJsonPath('props.translations.Dark theme', 'Dark theme')
        ->assertJsonPath('props.translations.Free tools & templates', 'Free tools & templates')
        ->assertJsonPath('props.translations.Reviewed purchase terms', 'Reviewed purchase terms')
        ->assertJsonPath('props.translations.Review purchase terms', 'Review purchase terms')
        ->assertJsonMissingPath('props.translations.Accept order')
        ->assertJsonMissingPath('props.translations.Trial balance');
    expect($english->json('props.translations')['Review the exact price and conditions before accepting an order.'])->toBe('Review the exact price and conditions before accepting an order.');
    $englishKey = collect($english->json('onceProps', []))->search(fn ($meta) => $meta['prop'] === 'translations');
    expect($englishKey)->toBeString()->not->toBe($key);

    $member = User::factory()->create(['locale' => 'fr-TG']);
    $this->actingAs($member);
    $this->get('/en/', $headers)->assertOk()
        ->assertJsonPath('props.locale', 'en')
        ->assertJsonPath('props.translations.Built for how you work', 'Built for how you work');
    $staff = $this->get('/dashboard', $headers + ['X-Inertia-Except-Once-Props' => $key])->assertOk()
        ->assertJsonPath('props.locale', 'fr')
        ->assertJsonPath('props.translations.Trial balance', 'Balance comptable');
    $staffKey = collect($staff->json('onceProps', []))->search(fn ($meta) => $meta['prop'] === 'translations');
    expect($staffKey)->toBeString()->toStartWith('workspace-translations:fr:')->not->toBe($key);
});

it('reflects the public route language in form validation without submitting anything', function () {
    $response = $this->postJson('/fr/contact', [])->assertUnprocessable()->assertJsonValidationErrors('name');
    expect($response->json('errors.name.0'))->toStartWith('Le champ');
    $this->actingAs(User::factory()->create(['locale' => 'fr-TG']));
    $response = $this->postJson('/en/contact', [])->assertUnprocessable()->assertJsonValidationErrors('name');
    expect($response->json('errors.name.0'))->toStartWith('The');
});

it('covers the resource and sample interface keys in both public languages', function () {
    $paths = [
        'resources/js/pages/site/resources.tsx',
        'resources/js/pages/site/components/LibrarySample.tsx',
        'resources/js/pages/site/components/ToolShowcase.tsx',
    ];
    $keys = [];
    foreach ($paths as $path) {
        $source = file_get_contents(base_path($path));
        expect($source)->toContain('useT()')->not->toContain('const t = (en:');
        preg_match_all(<<<'REGEX'
/\bt\(\s*(['"])((?:\\.|(?!\1).)*?)\1\s*,?\s*\)/s
REGEX, $source, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $keys[] = $match[2];
        }
    }
    $keys = array_values(array_unique($keys));
    expect($keys)->toHaveCount(32);
    foreach (['en', 'fr'] as $locale) {
        $catalogue = PublicSiteTranslations::forLocale($locale);
        expect(array_diff($keys, array_keys($catalogue)))->toBe([]);
    }
});

it('covers the contact and offer interface keys in both public languages', function () {
    $keys = [];
    foreach (['contact.tsx', 'offer.tsx'] as $page) {
        $source = file_get_contents(base_path('resources/js/pages/site/'.$page));
        expect($source)->toContain('useT()')->not->toContain('const t = (en:');
        preg_match_all(<<<'REGEX'
/\bt\(\s*(['"])((?:\\.|(?!\1).)*?)\1\s*,?\s*\)/s
REGEX, $source, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $keys[] = $match[2];
        }
    }
    $keys = array_values(array_unique($keys));
    expect($keys)->toHaveCount(80);
    foreach (['en', 'fr'] as $locale) {
        expect(array_diff($keys, array_keys(PublicSiteTranslations::forLocale($locale))))->toBe([]);
    }
});

it('covers the reviewed fixed service request interface in both public languages', function () {
    $source = file_get_contents(base_path('resources/js/pages/site/offer-request.tsx'));
    expect($source)->toContain('useT()')->not->toContain('const t = (en:');
    preg_match_all(<<<'REGEX'
/\bt\(\s*(['"])((?:\\.|(?!\1).)*?)\1\s*,?\s*\)/s
REGEX, $source, $matches, PREG_SET_ORDER);
    $keys = array_values(array_unique(array_column($matches, 2)));
    expect($keys)->toHaveCount(27);
    foreach (['en', 'fr'] as $locale) {
        expect(array_diff($keys, array_keys(PublicSiteTranslations::forLocale($locale))))->toBe([]);
    }
});

it('covers the home and service planner interface keys in both public languages', function () {
    expect(file_get_contents(base_path('resources/js/pages/site/components/Front.tsx')))->not->toContain('One introduction for a whole team')->not->toContain('Tools built to fit.')->toContain('promotionHeadline');
    $keys = [];
    foreach (['components/Front.tsx', 'pricing.tsx'] as $page) {
        $source = file_get_contents(base_path('resources/js/pages/site/'.$page));
        expect($source)->toContain('useT()')->not->toContain('const t = (en:');
        preg_match_all(<<<'REGEX'
/\bt\(\s*(['"])((?:\\.|(?!\1).)*?)\1\s*,?\s*\)/s
REGEX, $source, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $keys[] = $match[2];
        }
    }
    $keys = array_values(array_unique($keys));
    expect($keys)->toHaveCount(51);
    foreach (['en', 'fr'] as $locale) {
        expect(array_diff($keys, array_keys(PublicSiteTranslations::forLocale($locale))))->toBe([]);
    }
});

it('covers the public interior interface keys in both public languages', function () {
    $source = file_get_contents(base_path('resources/js/pages/site/components/Interior.tsx'));
    expect($source)->toContain('useT()')->not->toContain('const t = (en:');
    preg_match_all(<<<'REGEX'
/\bt\(\s*(['"])((?:\\.|(?!\1).)*?)\1\s*,?\s*\)/s
REGEX, $source, $matches, PREG_SET_ORDER);
    $keys = array_values(array_unique(array_column($matches, 2)));
    expect($keys)->toHaveCount(107);
    foreach (['en', 'fr'] as $locale) {
        expect(array_diff($keys, array_keys(PublicSiteTranslations::forLocale($locale))))->toBe([]);
    }
});

it('covers the catalogue, product categories and development product interface in both public languages', function () {
    $keys = [];
    foreach (['products.tsx', 'components/DevelopmentProducts.tsx'] as $page) {
        $source = file_get_contents(base_path('resources/js/pages/site/'.$page));
        expect($source)->toContain('useT()')->not->toContain('const t = (en:');
        preg_match_all(<<<'REGEX'
/\bt\(\s*(['"])((?:\\.|(?!\1).)*?)\1\s*,?\s*\)/s
REGEX, $source, $matches, PREG_SET_ORDER);
        $keys = array_merge($keys, array_column($matches, 2));
    }
    $keys = array_values(array_unique($keys));
    expect($keys)->toHaveCount(30);
    $keys = array_merge($keys, [
        ':count published offers', 'All offers', 'Service offers', 'Service offer',
        'Software products', 'Brand & stationery templates', 'Books & guides',
        'Digital resources', 'Training',
    ]);
    foreach (['en', 'fr'] as $locale) {
        expect(array_diff($keys, array_keys(PublicSiteTranslations::forLocale($locale))))->toBe([]);
    }
});

it('covers the concept, identity and letterhead component interface keys in both public languages', function () {
    $keys = [];
    foreach (['concepts.tsx', 'discover.tsx', 'letterhead.tsx'] as $page) {
        $source = file_get_contents(base_path('resources/js/pages/site/'.$page));
        expect($source)->toContain('useT()')->not->toContain('const t = (en:');
        preg_match_all(<<<'REGEX'
/\bt\(\s*(['"])((?:\\.|(?!\1).)*?)\1\s*,?\s*\)/s
REGEX, $source, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $keys[] = $match[2];
        }
    }
    $keys = array_values(array_unique($keys));
    expect($keys)->toHaveCount(165);
    foreach (['en', 'fr'] as $locale) {
        expect(array_diff($keys, array_keys(PublicSiteTranslations::forLocale($locale))))->toBe([]);
    }
});

it('keeps careers interface words separate from published vacancy content and preserves the draft Arabic glossary', function () {
    $careers = file_get_contents(base_path('resources/js/pages/site/careers.tsx'));
    $roles = file_get_contents(base_path('resources/js/pages/site/components/OpenRoles.tsx'));
    expect($careers)->toContain('useT()')->not->toContain('careerText(lang)');
    expect($roles)->toContain('useT()')->not->toContain('careerText(lang)', 't(role.title)', 't(job.title)', 't(applied)', 't(item)', 't(text)');
    $reference = json_decode(file_get_contents(lang_path('reference/ar/public-careers.json')), true, flags: JSON_THROW_ON_ERROR);
    expect($reference)->toHaveCount(60);
    foreach (['en', 'fr'] as $locale) {
        expect(array_diff(array_keys($reference), array_keys(PublicSiteTranslations::forLocale($locale))))->toBe([]);
    }
});

it('uses canonical translated page metadata, navigation and unavailable-page labels', function () {
    $paths = [
        'content/titles.ts',
        'components/Directory.tsx',
        'studio-page.tsx',
        'not-found.tsx',
    ];
    foreach ($paths as $path) {
        $source = file_get_contents(base_path('resources/js/pages/site/'.$path));
        expect($source)->toContain('useT()')->not->toContain('const t = (en:', "lang === 'fr'", "lang === 'en'");
        preg_match_all(<<<'REGEX'
/\bt\(\s*(['"])((?:\\.|(?!\1).)*?)\1\s*,?\s*\)/s
REGEX, $source, $matches, PREG_SET_ORDER);
        $keys = array_values(array_unique(array_column($matches, 2)));
        expect($keys)->not->toBeEmpty();
        foreach (['en', 'fr'] as $locale) {
            expect(array_diff($keys, array_keys(PublicSiteTranslations::forLocale($locale))))->toBe([]);
        }
    }
});

it('uses a locale-neutral stage phrase map and keeps the prior Arabic stage glossary inactive', function () {
    $source = file_get_contents(base_path('resources/js/pages/site/stage.tsx'));
    expect($source)->toContain('useT()', 'stageKeys')->not->toContain('stageCopy', "lang === 'fr'");
    $map = file_get_contents(base_path('resources/js/pages/site/lib/stageKeys.ts'));
    preg_match_all(<<<'REGEX'
/^\s*[a-zA-Z][a-zA-Z0-9]*:\s*(['"])((?:\.|(?!\1).)*?)\1,?\s*$/m
REGEX, $map, $matches, PREG_SET_ORDER);
    $keys = array_column($matches, 2);
    expect($keys)->toHaveCount(83);
    foreach (['en', 'fr'] as $locale) {
        expect(array_diff($keys, array_keys(PublicSiteTranslations::forLocale($locale))))->toBe([]);
    }
    $reference = json_decode(file_get_contents(lang_path('reference/ar/public-stages.json')), true, flags: JSON_THROW_ON_ERROR);
    expect($reference)->toHaveCount(83);
});

it('shares route-locale currency formatting between SSR and dynamic public values', function () {
    $root = base_path('resources/js/pages/site/lib/');
    expect(file_get_contents($root.'model.ts'))->toContain('publicFormats(lang).money(n)');
    expect(file_get_contents($root.'formats.ts'))->toContain('publicFormats(lang)');
    foreach (['brief.ts', 'discovery.ts', 'stages.ts', 'interiorLive.ts'] as $path) {
        expect(file_get_contents($root.$path))->not->toContain("toLocaleString('fr-FR')", "new Intl.NumberFormat('fr-FR')");
    }
});

it('uses plain client-facing method names without changing the internal methodology or public routes', function () {
    $public = PublicSiteTranslations::forLocale('fr');
    expect($public['Understand your needs'])->toBe('Comprendre vos besoins')
        ->and($public['Build your solution'])->toBe('Créer votre solution')
        ->and($public['Put it to work'])->toBe('Mettre en service')
        ->and($public)->not->toHaveKeys(['Discover', 'Develop', 'Deploy']);
    $source = file_get_contents(resource_path('js/pages/site/components/Interior.tsx'));
    expect($source)->toContain("t('Understand your needs')", "t('Build your solution')", "t('Put it to work')")
        ->not->toContain("t('Discover')", "t('Develop')", "t('Deploy')");
    $internal = WorkspaceTranslations::forLocale('en');
    expect($internal)->toHaveKeys(['Discover', 'Develop', 'Deploy']);
});
