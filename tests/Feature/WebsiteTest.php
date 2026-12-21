<?php

use App\Contracts\Publishing\PublishedEntry;
use App\Contracts\Publishing\PublishedWebsite;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\withSession;

uses(TestCase::class, RefreshDatabase::class);

it('renders both public languages and returns a real localized 404', function () {
    get('/en/')->assertInertia(fn ($page) => $page->component('welcome')->where('lang', 'en'));
    get('/fr/services/identity')->assertInertia(fn ($page) => $page->component('site/interior')->where('path', 'services/identity')->where('lang', 'fr'));
    get('/fr/no-such-page')->assertNotFound()->assertInertia(fn ($page) => $page->component('site/not-found')->where('lang', 'fr'));
});

it('uses published content from the configured public organization', function () {
    $org = Organization::create(['name' => 'Studio', 'slug' => 'elcomware-studio', 'currency' => 'XOF']);
    $feed = Mockery::mock(PublishedWebsite::class);
    $feed->shouldReceive('entries')->with($org->id)->once()->andReturn([new PublishedEntry('story', 'story', '2026-12-20', ['en' => ['title' => 'Live story']])]);
    app()->instance(PublishedWebsite::class, $feed);
    get('/en/about')->assertInertia(fn ($page) => $page->where('entries.0.published.en.title', 'Live story')->missing('entries.0.draft'));
});

it('withholds demo identities on both production sign-ins', function () {
    User::factory()->create(['email' => 'test@example.com']);
    User::factory()->create(['email' => 'client@lome-academy.example']);
    get('/login')->assertInertia(fn ($page) => $page->where('client', false)->has('demo.presets'));
    get('/portal')->assertInertia(fn ($page) => $page->where('client', true)->has('demo.presets'));
    app()->detectEnvironment(fn () => 'production');
    get('/login')->assertInertia(fn ($page) => $page->missing('accounts')->where('demo', null));
    get('/portal')->assertInertia(fn ($page) => $page->missing('accounts')->where('demo', null));
});

it('only offers fictional sign-in presets outside production', function () {
    get('/login')->assertInertia(fn ($page) => $page->has('demo.presets', 3));
    get('/portal')->assertInertia(fn ($page) => $page->has('demo.presets', 1));
    app()->detectEnvironment(fn () => 'production');
    get('/login')->assertInertia(fn ($page) => $page->where('demo', null));
    get('/portal')->assertInertia(fn ($page) => $page->where('demo', null));
});

it('renders workspace misses in the shell for authenticated page visits only', function () {
    foreach (['/work/acme/unknown', '/dashboard/missing', '/settings/missing'] as $uri) {
        get($uri)->assertNotFound()->assertInertia(fn ($page) => $page->component('site/not-found'));
    }
    $user = User::factory()->create();
    actingAs($user);
    foreach (['/work/acme/unknown', '/dashboard/missing', '/settings/missing', '/work/nonexistent-org/delivery'] as $uri) {
        get($uri)->assertNotFound()->assertInertia(fn ($page) => $page->component('workspace/not-found')->where('auth.user.id', $user->id)->has('workspace.organizations'));
        get($uri, ['X-Inertia' => 'true', 'X-Inertia-Version' => Inertia\Inertia::getVersion()])->assertNotFound()->assertHeader('X-Inertia', 'true')->assertJsonPath('component', 'workspace/not-found')->assertJsonPath('props.auth.user.id', $user->id);
    }
    get('/not-a-page')->assertNotFound()->assertInertia(fn ($page) => $page->component('site/not-found'));
});

it('hands successful inertia logins back to the browser at their intended destination', function () {
    $user = User::factory()->create();
    withSession(['url.intended' => url('/work/example/support')]);
    post('/login', ['email' => $user->email, 'password' => 'password'], ['X-Inertia' => 'true'])->assertStatus(409)->assertHeader('X-Inertia-Location', url('/work/example/support'));
    assertAuthenticatedAs($user);
});
