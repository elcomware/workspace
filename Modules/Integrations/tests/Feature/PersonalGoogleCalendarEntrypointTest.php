<?php

namespace Modules\Integrations\Tests\Feature;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Integrations\Services\Google\PersonalCalendarProvisioning;
use Tests\TestCase;

final class PersonalGoogleCalendarEntrypointTest extends TestCase
{
    use RefreshDatabase;

    private const CALLBACK = '/integrations/connections/google-calendar/callback';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config([
            'app.url' => 'https://workspace.example.test',
            'integrations-google-calendar.client_id' => 'fixture-calendar-client.apps.googleusercontent.com',
            'integrations-google-calendar.client_secret' => 'fixture-calendar-secret-never-projected',
            'integrations-google-calendar.redirect_uri' => 'https://workspace.example.test'.self::CALLBACK,
            'integrations-google-calendar.event_namespace' => 'fixture-events',
        ]);
        Http::preventStrayRequests();
    }

    public function test_default_disabled_never_creates_an_attempt_or_calls_google(): void
    {
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Calendar pilot', 'calendar-pilot');
        $base = '/work/'.$org->slug.'/integrations/connections/google-calendar';
        $this->actingAs($owner)->getJson($base)->assertOk()
            ->assertExactJson(['provider' => 'google_calendar', 'state' => 'disabled', 'calendar' => 'not_available', 'generation' => null, 'canDisconnect' => false])
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');
        $this->post($base.'/connect', ['confirmed' => true])->assertNotFound();
        $this->deleteJson($base, ['confirmed' => true])->assertNotFound();
        $this->get(self::CALLBACK.'?state='.str_repeat('a', 64).'&code=synthetic')->assertNotFound()
            ->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringNotContainsString('?', (string) session('_previous.url'));
        $this->assertStringNotContainsString('synthetic', (string) session('_previous.url'));
        $this->assertDatabaseCount('personal_google_calendar_connections', 0);
        $this->assertDatabaseCount('personal_calendar_provisions', 0);
        $this->assertDatabaseCount('personal_calendar_outbox', 0);
        Http::assertNothingSent();
    }

    public function test_ordinary_actor_can_consent_only_for_their_own_exact_workspace_session_and_state(): void
    {
        config(['integrations-google-calendar.enabled' => true]);
        $this->fakeGoogle();
        $directory = app(OrganizationProvisioning::class);
        $owner = User::factory()->create();
        $ordinary = User::factory()->create();
        $org = $directory->bootstrap($owner, 'Calendar pilot', 'calendar-pilot');
        $other = $directory->bootstrap($owner, 'Calendar other', 'calendar-other');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        $otherActor = Membership::query()->where('organization_id', $other->id)->where('user_id', $owner->id)->sole();
        $directory->addMember($org, $ordinary, 'Ordinary', 'member', $actor);
        $directory->addMember($other, $ordinary, 'Ordinary', 'member', $otherActor);
        $base = '/work/'.$org->slug.'/integrations/connections/google-calendar';
        $elsewhere = '/work/'.$other->slug.'/integrations/connections/google-calendar';

        $this->actingAs($ordinary)->getJson($base)->assertExactJson([
            'provider' => 'google_calendar', 'state' => 'disconnected', 'calendar' => 'not_available', 'generation' => null, 'canDisconnect' => false,
        ]);
        $this->post($base.'/connect')->assertUnprocessable();
        $start = $this->post($base.'/connect', ['confirmed' => true])->assertStatus(303)->assertHeader('Referrer-Policy', 'no-referrer');
        $session = $start->getCookie((string) config('session.cookie'))->getValue();
        $url = $start->headers->get('Location');
        $this->assertIsString($url);
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
        $this->assertSame('openid email https://www.googleapis.com/auth/calendar.app.created', $params['scope']);
        $this->assertSame('S256', $params['code_challenge_method']);
        $this->assertArrayNotHasKey('client_secret', $params);
        $state = $params['state'];
        $this->assertIsString($state);
        $this->withCookie((string) config('session.cookie'), $session);
        $this->getJson($base)->assertJsonPath('state', 'connecting');
        $this->getJson($elsewhere)->assertJsonPath('state', 'disconnected');
        $link = self::CALLBACK.'?'.http_build_query(['state' => $state, 'code' => 'fixture-code', 'iss' => 'https://accounts.google.com']);
        $forged = $this->get($link.'&state='.$state, ['X-Inertia' => 'true', 'X-Inertia-Version' => 'stale-version'])->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
        $forged->assertHeaderMissing('X-Inertia-Location')->assertDontSee($state)->assertDontSee('fixture-code');
        $this->assertStringNotContainsString($state, (string) session('_previous.url'));
        $this->assertStringNotContainsString('fixture-code', (string) session('_previous.url'));
        $this->assertStringNotContainsString('?', (string) session('_previous.url'));
        $this->get(self::CALLBACK.'?state%5B%5D='.$state.'&code=fixture-code')->assertNotFound();
        $this->get($link.'&error=access_denied')->assertNotFound();
        $this->get(self::CALLBACK.'?state='.$state.'&code=fixture-code&iss=https%3A%2F%2Fwrong.example.test')->assertNotFound();
        $this->actingAs($owner)->get($link)->assertNotFound();
        $this->actingAs($ordinary)->withCookie((string) config('session.cookie'), str_repeat('b', 40))->get($link)->assertNotFound();
        $this->withCookie((string) config('session.cookie'), $session);
        Http::assertNothingSent();

        // A second workspace can have its own independent attempt, not a source of a client-selected redirect.
        $otherStart = $this->post($elsewhere.'/connect', ['confirmed' => true])->assertStatus(303);
        $otherSession = $otherStart->getCookie((string) config('session.cookie'))->getValue();
        $this->assertSame($session, $otherSession);
        $this->get($link.'&organization='.$other->id)->assertRedirect('/work/'.$org->slug.'/my-work/calendar')
            ->assertStatus(303)->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringNotContainsString($state, (string) session('_previous.url'));
        $this->assertStringNotContainsString('fixture-code', (string) session('_previous.url'));
        $this->assertStringNotContainsString('?', (string) session('_previous.url'));
        $this->get($link)->assertNotFound();
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $provider): bool => $provider->url() === 'https://oauth2.googleapis.com/token'
            && $provider['code'] === 'fixture-code' && is_string($provider['code_verifier']) && strlen($provider['code_verifier']) >= 43);

        $status = $this->getJson($base)->assertOk()->assertJsonPath('state', 'connected')->assertJsonPath('calendar', 'not_created')
            ->assertDontSee('fixture-calendar-secret-never-projected')->assertDontSee('private-calendar@example.test')
            ->assertDontSee('fixture-calendar-access')->assertDontSee('fixture-calendar-refresh')->assertDontSee('fixture-calendar-subject');
        $generation = $status->json('generation');
        $this->assertIsInt($generation);
        $this->getJson($elsewhere)->assertJsonPath('state', 'connecting');
        $this->actingAs($owner)->getJson($base)->assertJsonPath('state', 'disconnected');
        $this->actingAs($ordinary);
        $this->assertDatabaseCount('personal_calendar_provisions', 0);
        $this->assertDatabaseCount('personal_calendar_outbox', 0);
        $this->assertDatabaseCount('google_drive_connections', 0);
        $this->assertStringNotContainsString('fixture-calendar-refresh', (string) DB::table('personal_google_calendar_connections')->where('organization_id', $org->id)->value('refresh_token'));

        // Read-only status reflects an independently explicit local provision request without provider creation.
        app(PersonalCalendarProvisioning::class)->request($org, $ordinary, $generation);
        $this->getJson($base)->assertJsonPath('state', 'connected')->assertJsonPath('calendar', 'setup_pending');
        config(['integrations-google-calendar.enabled' => false]);
        $this->getJson($base)->assertJsonPath('state', 'disabled')->assertJsonPath('canDisconnect', true);
        $this->deleteJson($base, ['confirmed' => true])->assertOk()->assertJsonPath('state', 'disabled')->assertJsonPath('canDisconnect', false);
        config(['integrations-google-calendar.enabled' => true]);
        $this->assertDatabaseHas('personal_google_calendar_connections', ['organization_id' => $org->id, 'subject' => null, 'access_token' => null, 'refresh_token' => null]);
        $this->assertDatabaseHas('personal_calendar_provisions', ['organization_id' => $org->id, 'state' => 'invalidated']);
        $this->getJson($elsewhere)->assertJsonPath('state', 'connecting');
        Http::assertSentCount(2);
    }

    public function test_denial_replay_and_mid_exchange_disable_fail_closed_without_redirecting_to_sign_in(): void
    {
        config(['integrations-google-calendar.enabled' => true]);
        Http::fake([
            'https://oauth2.googleapis.com/token' => static function () {
                config(['integrations-google-calendar.enabled' => false]);

                return Http::response([
                    'access_token' => 'fixture-calendar-access', 'refresh_token' => 'fixture-calendar-refresh',
                    'expires_in' => 3600, 'token_type' => 'Bearer', 'scope' => 'openid email https://www.googleapis.com/auth/calendar.app.created',
                ]);
            },
        ]);
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Calendar pilot', 'calendar-pilot');
        $base = '/work/'.$org->slug.'/integrations/connections/google-calendar';
        $this->get(self::CALLBACK.'?state='.str_repeat('a', 64).'&code=private-code')->assertNotFound()
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertSessionMissing('url.intended');
        $this->actingAs($owner);
        $first = $this->post($base.'/connect', ['confirmed' => true])->assertStatus(303);
        $this->withCookie((string) config('session.cookie'), $first->getCookie((string) config('session.cookie'))->getValue());
        parse_str((string) parse_url((string) $first->headers->get('Location'), PHP_URL_QUERY), $firstQuery);
        $denied = self::CALLBACK.'?'.http_build_query(['state' => $firstQuery['state'], 'error' => 'access_denied', 'error_description' => 'private-provider-error']);
        $this->get($denied)->assertRedirect('/work/'.$org->slug.'/my-work/calendar');
        $this->assertStringNotContainsString('private-provider-error', (string) session('_previous.url'));
        $this->assertStringNotContainsString('?', (string) session('_previous.url'));
        $this->get($denied)->assertNotFound();
        $this->getJson($base)->assertJsonPath('state', 'disconnected');
        Http::assertNothingSent();

        $second = $this->post($base.'/connect', ['confirmed' => true])->assertStatus(303);
        $this->withCookie((string) config('session.cookie'), $second->getCookie((string) config('session.cookie'))->getValue());
        parse_str((string) parse_url((string) $second->headers->get('Location'), PHP_URL_QUERY), $secondQuery);
        $this->get(self::CALLBACK.'?'.http_build_query(['state' => $secondQuery['state'], 'code' => 'fixture-code', 'iss' => 'https://accounts.google.com']))
            ->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
        Http::assertSentCount(1);
        $this->getJson($base)->assertJsonPath('state', 'disabled');
        $this->assertDatabaseHas('personal_google_calendar_connections', ['organization_id' => $org->id, 'subject' => null, 'access_token' => null, 'refresh_token' => null, 'state_digest' => null]);
        $this->assertDatabaseCount('personal_calendar_provisions', 0);
        $this->assertDatabaseCount('personal_calendar_outbox', 0);
    }

    private function fakeGoogle(): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fixture-calendar-access', 'refresh_token' => 'fixture-calendar-refresh',
                'expires_in' => 3600, 'token_type' => 'Bearer', 'scope' => 'openid email https://www.googleapis.com/auth/calendar.app.created',
            ]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'fixture-calendar-subject', 'email' => 'private-calendar@example.test', 'email_verified' => true,
            ]),
        ]);
    }
}
