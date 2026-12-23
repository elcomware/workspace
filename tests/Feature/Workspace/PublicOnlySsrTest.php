<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;

it('renders only anonymous public routes through the production SSR gateway', function () {
    $this->app->instance('env', 'production');
    config([
        'inertia.ssr.enabled' => true,
        'inertia.ssr.ensure_bundle_exists' => false,
    ]);
    Http::fake([
        'http://127.0.0.1:13714/render' => Http::response([
            'head' => [],
            'body' => '<div id="app">Synthetic rendered public page</div>',
        ]),
    ]);

    $this->get('/en/about/')->assertOk()->assertSee('Synthetic rendered public page');
    Http::assertSentCount(1);
    $this->get('/fr/about/')->assertOk()->assertSee('Synthetic rendered public page');
    Http::assertSentCount(2);

    $this->get('/login')->assertOk()->assertDontSee('Synthetic rendered public page');
    $this->get('/en/about/?layout-preview=synthetic')->assertOk()->assertDontSee('Synthetic rendered public page');
    Http::assertSentCount(2);

    $this->actingAs(User::factory()->create())->get('/en/about/')->assertOk()->assertDontSee('Synthetic rendered public page');
    Http::assertSentCount(2);

    config(['inertia.ssr.enabled' => false]);
    $this->get('/fr/about/')->assertOk()->assertDontSee('Synthetic rendered public page');
    Http::assertSentCount(2);
});
