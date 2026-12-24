<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Support\PublicSiteRoutes;
use Illuminate\Http\Request;

it('exposes an explicitly first-party case in both locale routes with verifiable local evidence', function () {
    config(['app.url' => 'https://public.example.test', 'inertia.ssr.enabled' => false]);
    $headers = [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(Request::create('/fr/work/workspace-editor/')),
    ];
    foreach (['en', 'fr'] as $locale) {
        $this->get('/'.$locale.'/work/workspace-editor/', $headers)->assertOk()
            ->assertJsonPath('component', 'site/workspace-case')
            ->assertJsonPath('props.locale', $locale)
            ->assertJsonPath('props.translations.A bilingual publishing desk', $locale === 'fr' ? 'Un espace de publication bilingue' : 'A bilingual publishing desk');
        $this->get('/'.$locale.'/work/workspace-editor/')->assertOk()
            ->assertSee('rel="canonical"', false);
    }
    expect(PublicSiteRoutes::knownBriefSource('work/workspace-editor'))->toBe('work/workspace-editor');
    foreach ([
        'before-desktop.webp' => 'a42577091add16ecbc84e1e4cf8bf4c848df6feb490edaacb69c730a9c3325f1',
        'before-mobile.webp' => 'f3b5ec15712dab5e57dad35289c88ca438951f98653a7810dca3e837958a5721',
        'after-desktop.webp' => 'b7a4146b861c3eb68d292cbd3094b2fe54b6b4e0f57fada7e726259d828419b9',
        'after-mobile.webp' => '2a7d2a5b93c6b4363e7dafd95caf795ad260e67e6eedde479e73d57cf2a98160',
    ] as $file => $hash) {
        expect(hash_file('sha256', public_path('showcases/workspace-editor/'.$file)))->toBe($hash);
    }
});
