<?php

use App\Contracts\Publishing\PublishedEntry;
use App\Contracts\Publishing\PublishedWebsite;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('keeps the published example and homepage fallback aligned in both languages', function () {
    $fixture = fn (string $path): array => json_decode((string) file_get_contents(base_path($path)), true, flags: JSON_THROW_ON_ERROR);
    $fallback = collect($fixture('resources/js/pages/site/content/entries.json'))->keyBy('id');
    $demo = collect($fixture('Modules/Publishing/database/seeders/data/cms-entries.json'))->keyBy('id');

    $expected = [
        'home' => ['Build for how you work.', 'Conçu pour votre façon de travailler.'],
        'identity' => ['Identity and media', 'Identité et communication'],
        'technology' => ['Digital workflows', 'Outils et processus numériques'],
        'environment' => ['Workspaces and labs', 'Espaces de travail et laboratoires'],
    ];

    foreach ($expected as $id => [$en, $fr]) {
        foreach (['en' => $en, 'fr' => $fr] as $locale => $title) {
            expect($fallback[$id]['published'][$locale]['title'])->toBe($title)
                ->and($fallback[$id]['published'][$locale])->toBe($demo[$id]['published'][$locale]);
        }
    }
});

it('keeps the localized service paths canonical with editor-published public copy and no synthetic internal marker', function () {
    config(['app.url' => 'https://public.example.test', 'inertia.ssr.enabled' => false]);
    $organization = Organization::create(['name' => 'Studio', 'slug' => 'elcomware-studio', 'currency' => 'XOF']);
    $website = Mockery::mock(PublishedWebsite::class);
    $website->shouldReceive('entries')->with($organization->id)->andReturn([
        new PublishedEntry('technology', 'service', '2026-12-22', [
            'en' => ['title' => 'Approved public heading EN'],
            'fr' => ['title' => 'Approved public heading FR'],
        ]),
    ]);
    app()->instance(PublishedWebsite::class, $website);

    foreach (['en', 'fr'] as $locale) {
        $this->get("/{$locale}/services/technology/")
            ->assertOk()
            ->assertSee("<link rel=\"canonical\" href=\"https://public.example.test/{$locale}/services/technology/\">", false)
            ->assertSee('<link rel="alternate" hreflang="fr" href="https://public.example.test/fr/services/technology/">', false)
            ->assertDontSee('INTERNAL-B4W-SYNTHETIC-TARGET', false)
            ->assertInertia(fn ($page) => $page->where('path', 'services/technology')->where('lang', $locale)
                ->where("entries.0.published.{$locale}.title", 'Approved public heading '.strtoupper($locale))
                ->missing('entries.0.draft')->missing('entries.1'));
    }
});
