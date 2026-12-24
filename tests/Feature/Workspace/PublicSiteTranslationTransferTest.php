<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Http\Request;

it('uses the explicit public route language and sends only its navigation catalogue', function () {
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
        ->assertJsonMissingPath('props.translations.Trial balance');
    expect($public->json('props.translations'))->toHaveCount(11);
    $key = collect($public->json('onceProps', []))->search(fn ($meta) => $meta['prop'] === 'translations');
    expect($key)->toBeString()->toStartWith('public-site-ui:fr:');
    $loaded = $headers + ['X-Inertia-Except-Once-Props' => $key];
    $this->get('/fr/contact/', $loaded)->assertOk()->assertJsonMissingPath('props.translations');

    $english = $this->get('/en/', $loaded)->assertOk()
        ->assertJsonPath('props.locale', 'en')
        ->assertJsonPath('props.translations.Dark theme', 'Dark theme')
        ->assertJsonMissingPath('props.translations.Trial balance');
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
