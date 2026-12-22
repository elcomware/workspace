<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

it('reuses a loaded translation catalogue but sends a new locale and revised copy', function () {
    $dir = sys_get_temp_dir().'/workspace-translation-transfer-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($dir);
    $original = app()->langPath();
    try {
        app()->useLangPath($dir);
        File::put($dir.'/en.json', '{"Example":"English"}');
        File::put($dir.'/fr.json', '{"Example":"Français"}');

        $user = User::factory()->create(['locale' => 'en-GB']);
        $this->actingAs($user);
        $headers = [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(Request::create('/dashboard')),
        ];
        $first = $this->get('/dashboard', $headers)->assertOk()
            ->assertJsonPath('props.translations.Example', 'English');
        $key = collect($first->json('onceProps', []))->search(fn ($meta) => $meta['prop'] === 'translations');
        expect($key)->toBeString();

        $loaded = $headers + ['X-Inertia-Except-Once-Props' => $key];
        $this->get('/work', $loaded)->assertOk()->assertJsonMissingPath('props.translations');

        $user->update(['locale' => 'fr-TG']);
        $translated = $this->get('/dashboard', $loaded)->assertOk()
            ->assertJsonPath('props.locale', 'fr')
            ->assertJsonPath('props.translations.Example', 'Français');
        $frenchKey = collect($translated->json('onceProps', []))->search(fn ($meta) => $meta['prop'] === 'translations');
        expect($frenchKey)->toBeString()->not->toBe($key);

        File::put($dir.'/fr.json', '{"Example":"Nouveau"}');
        $this->get('/dashboard', $headers + ['X-Inertia-Except-Once-Props' => $frenchKey])
            ->assertOk()->assertJsonPath('props.translations.Example', 'Nouveau');
    } finally {
        app()->useLangPath($original);
        File::deleteDirectory($dir);
    }
});
