<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('renders canonical and real alternates in initial HTML using the configured origin', function () {
    config(['app.url' => 'https://public.example.test', 'inertia.ssr.enabled' => false]);

    $this->withHeader('Host', 'attacker.example.test')->get('/fr/brief?campaign=synthetic&utm_source=synthetic')
        ->assertOk()
        ->assertSee('<html lang="fr"', false)
        ->assertSee('<link rel="canonical" href="https://public.example.test/fr/contact/">', false)
        ->assertSee('<link rel="alternate" hreflang="en" href="https://public.example.test/en/contact/">', false)
        ->assertSee('<link rel="alternate" hreflang="fr" href="https://public.example.test/fr/contact/">', false)
        ->assertSee('<link rel="alternate" hreflang="x-default" href="https://public.example.test/en/contact/">', false)
        ->assertDontSee('<link rel="canonical" href="https://attacker.example.test', false)
        ->assertDontSee('/fr/contact/?campaign=', false);

    $this->get('/en/')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="https://public.example.test/en/">', false)
        ->assertSee('<link rel="alternate" hreflang="en" href="https://public.example.test/en/">', false)
        ->assertSee('<link rel="alternate" hreflang="fr" href="https://public.example.test/fr/">', false)
        ->assertSee('<link rel="alternate" hreflang="x-default" href="https://public.example.test/en/">', false);

    $this->get('/en/about/?layout-preview=synthetic')
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertDontSee('<link rel="canonical"', false);

    $this->get('/fr/unknown-marketing-page')
        ->assertNotFound()
        ->assertSee('<html lang="fr"', false)
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertDontSee('<link rel="alternate"', false);

    $this->get('/en/page?slug[]=invalid')
        ->assertNotFound()
        ->assertSee('<meta name="robots" content="noindex">', false);
});

it('lists only fixed public routes in a well-formed sitemap', function () {
    config(['app.url' => 'https://public.example.test']);

    $response = $this->withHeader('Host', 'attacker.example.test')->get('/sitemap.xml?preview=synthetic')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

    $xml = simplexml_load_string($response->getContent());
    expect($xml)->not->toBeFalse();
    $urls = [];
    foreach ($xml->url as $route) {
        $urls[] = (string) $route->loc;
    }
    expect($urls)->toContain('https://public.example.test/en/', 'https://public.example.test/fr/', 'https://public.example.test/fr/services/identity/')
        ->and($urls)->not->toContain('https://public.example.test/', 'https://public.example.test/en/brief/', 'https://public.example.test/en/page/')
        ->and(count($urls))->toBe(count(array_unique($urls)));
    foreach ($urls as $url) {
        expect($url)->toMatch('~^https://public\.example\.test/(en|fr)/([a-z-]+/)*$~')
            ->not->toContain('/preview/', '/workspaces/', '/portal/');
    }
});

it('does not use an invalid configured origin or fall back to the request host', function () {
    config(['app.url' => 'https://public.example.test/path?secret=one']);

    $this->withHeader('Host', 'untrusted.example.test')->get('/en/contact')
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertDontSee('<link rel="canonical"', false);
    $this->get('/sitemap.xml')->assertServiceUnavailable();
});

it('keeps the apex compatible while providing symmetric locale homes', function () {
    config(['app.url' => 'https://public.example.test', 'inertia.ssr.enabled' => false]);

    $this->get('/')->assertOk()->assertSee('<link rel="canonical" href="https://public.example.test/en/">', false);
    config(['workspace.public_apex_redirect' => true]);
    $this->get('/')->assertStatus(302)->assertHeader('Location', '/en/');
    $this->get('/?utm_source=launch')->assertStatus(302)->assertHeader('Location', '/en/?utm_source=launch')
        ->assertHeader('Cache-Control', 'no-store, private');
    $this->get('/en')->assertOk()->assertSee('<link rel="canonical" href="https://public.example.test/en/">', false);
    $this->get('/fr')->assertOk()->assertSee('<link rel="canonical" href="https://public.example.test/fr/">', false);
    $this->get('/en/')->assertOk()->assertSee('<link rel="canonical" href="https://public.example.test/en/">', false);
    $this->get('/fr/')->assertOk()
        ->assertSee('<link rel="canonical" href="https://public.example.test/fr/">', false)
        ->assertSee('<link rel="alternate" hreflang="en" href="https://public.example.test/en/">', false);
    $this->get('/?layout-preview=synthetic-preview')->assertOk()
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertDontSee('<link rel="canonical"', false);
    $this->get('/en/?layout-preview=synthetic-preview')->assertOk()
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertDontSee('<link rel="canonical"', false);
});

it('chooses a supported visitor language at the apex without overriding explicit locale pages', function () {
    config(['app.url' => 'https://public.example.test', 'inertia.ssr.enabled' => false]);

    $redirect = $this->withHeader('Accept-Language', 'fr-CA,fr;q=0.9,en;q=0.6')->get('/?utm_source=launch')
        ->assertStatus(302)->assertHeader('Location', '/fr/?utm_source=launch')
        ->assertHeader('Cache-Control', 'no-store, private');
    expect($redirect->baseResponse->getVary())->toContain('Accept-Language');
    $this->get('/en/')->assertOk()->assertSee('<link rel="canonical" href="https://public.example.test/en/">', false);
    $this->withHeader('Accept-Language', 'de-DE,de;q=0.9')->get('/')
        ->assertOk()->assertSee('<link rel="canonical" href="https://public.example.test/en/">', false)
        ->assertHeader('Cache-Control', 'no-store, private');

    config(['workspace.public_apex_redirect' => true]);
    $this->withHeader('Accept-Language', 'en-GB,en;q=0.9,fr;q=0.2')->get('/')
        ->assertStatus(302)->assertHeader('Location', '/en/');
    $this->withHeader('Accept-Language', 'en;q=0.2,fr;q=0.9')->get('/')
        ->assertStatus(302)->assertHeader('Location', '/fr/');
    $this->get('/?layout-preview=synthetic-preview')->assertOk()
        ->assertSee('<meta name="robots" content="noindex">', false);
});

it('honours a signed-in member language at the apex before browser preference', function () {
    config(['app.url' => 'https://public.example.test', 'inertia.ssr.enabled' => false]);
    $member = User::factory()->create(['locale' => 'fr-FR']);
    $this->actingAs($member)->withHeader('Accept-Language', 'en-GB')->get('/')
        ->assertStatus(302)->assertHeader('Location', '/fr/');
    $this->get('/en/')->assertOk()->assertSee('<link rel="canonical" href="https://public.example.test/en/">', false);
});
