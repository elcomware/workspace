<?php

namespace Modules\Integrations\Tests\Feature;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class HubSpotConnectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_hubspot_connection_is_explicit_verified_encrypted_replay_safe_and_workspace_scoped(): void
    {
        config([
            'app.url' => 'https://workspace.example.test',
            'integrations-hubspot.client_id' => 'synthetic-hubspot-client',
            'integrations-hubspot.client_secret' => 'synthetic-config-secret',
            'integrations-hubspot.redirect_uri' => 'https://workspace.example.test/integrations/connections/hubspot/callback',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://api.hubspot.com/oauth/2026-09/token' => Http::response([
                'access_token' => 'fixture-access-never-projected', 'refresh_token' => 'fixture-refresh-never-projected',
                'expires_in' => 3600, 'token_type' => 'Bearer', 'scopes' => ['oauth'], 'hub_id' => 123456,
            ]),
            'https://api.hubspot.com/oauth/2026-09/token/introspect' => Http::response([
                'hub_id' => 123456, 'active' => true, 'client_id' => 'synthetic-hubspot-client', 'scopes' => ['oauth'], 'token_use' => 'access_token', 'user' => 'installer@example.test',
            ]),
        ]);
        $dir = app(OrganizationProvisioning::class);
        $owner = User::factory()->create();
        $org = $dir->bootstrap($owner, 'North office', 'north-office');
        $other = $dir->bootstrap($owner, 'South office', 'south-office');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        $ordinary = User::factory()->create();
        $dir->addMember($org, $ordinary, 'Ordinary', 'member', $actor);
        $base = "/work/{$org->slug}/integrations/connections/hubspot";
        $elsewhere = "/work/{$other->slug}/integrations/connections/hubspot";
        $callback = '/integrations/connections/hubspot/callback';

        $this->actingAs($ordinary)->getJson($base)->assertForbidden();
        $this->postJson($base.'/connect')->assertForbidden();
        $this->actingAs($owner)->getJson($base)->assertOk()->assertJsonPath('state', 'disconnected');
        $response = $this->postJson($base.'/connect')->assertOk();
        $start = $response->json('authorizationUrl');
        $session = $response->getCookie((string) config('session.cookie'))->getValue();
        $this->assertNotNull($session);
        $this->withCookie((string) config('session.cookie'), $session);
        $this->assertIsString($start);
        $this->assertStringStartsWith('https://app.hubspot.com/oauth/authorize?', $start);
        parse_str((string) parse_url($start, PHP_URL_QUERY), $query);
        $this->assertSame('oauth', $query['scope']);
        $this->assertArrayNotHasKey('client_secret', $query);
        $this->assertIsString($query['state']);
        $link = $callback.'?'.http_build_query(['state' => $query['state'], 'code' => 'synthetic-code']);
        $this->actingAs($ordinary)->get($link)->assertNotFound();
        Http::assertNothingSent();
        $this->actingAs($owner)->get($link)->assertRedirect("/work/{$org->slug}/integrations");
        Http::assertSent(fn (Request $r): bool => $r->url() === 'https://api.hubspot.com/oauth/2026-09/token'
            && $r['code'] === 'synthetic-code' && $r['redirect_uri'] === 'https://workspace.example.test/integrations/connections/hubspot/callback');
        Http::assertSent(fn (Request $r): bool => $r->url() === 'https://api.hubspot.com/oauth/2026-09/token/introspect'
            && $r['token_type_hint'] === 'access_token' && $r['token'] === 'fixture-access-never-projected'
            && ! isset($r['access_token']));
        $this->get($link)->assertNotFound();
        Http::assertSentCount(2);
        $this->getJson($base)->assertOk()->assertJsonPath('displayName', 'HubSpot #123456')->assertJsonPath('state', 'connected')
            ->assertDontSee('fixture-refresh-never-projected')->assertDontSee('installer@example.test');
        $serialized = (string) DB::table('hubspot_connections')->where('organization_id', $org->id)->value('refresh_token');
        $this->assertNotSame('', $serialized);
        $this->assertStringNotContainsString('fixture-refresh-never-projected', $serialized);
        $this->travel(2)->hours();
        $this->getJson($base)->assertOk()->assertJsonPath('state', 'reauthorization_required')->assertJsonPath('canDisconnect', true);
        $this->travelBack();
        Http::assertSentCount(2);
        $this->getJson($elsewhere)->assertOk()->assertJsonPath('state', 'disconnected');
        $this->deleteJson($base)->assertOk()->assertJsonPath('state', 'disconnected');
        $this->assertDatabaseHas('hubspot_connections', ['organization_id' => $org->id, 'refresh_token' => null, 'access_token' => null]);
        Http::assertSentCount(2);
    }

    public function test_detach_supersedes_pending_attempt_and_wrong_browser_cannot_claim_it(): void
    {
        $this->configureHubSpot();
        Http::preventStrayRequests();
        Http::fake();
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'North office', 'pending-office');
        $base = "/work/{$org->slug}/integrations/connections/hubspot";

        [$path, $session] = $this->begin($owner, $base);
        $this->withCookie((string) config('session.cookie'), str_repeat('b', 40))->get($path)
            ->assertNotFound()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->withCookie((string) config('session.cookie'), $session)->deleteJson($base)->assertOk();
        $this->get($path)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_granular_consent_and_withdrawn_workspace_role_fail_closed(): void
    {
        $this->configureHubSpot();
        Http::preventStrayRequests();
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Consent office', 'consent-office');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        $base = "/work/{$org->slug}/integrations/connections/hubspot";
        $grant = [
            'access_token' => 'synthetic-access', 'refresh_token' => 'synthetic-refresh',
            'expires_in' => 3600, 'token_type' => 'Bearer',
        ];
        Http::fake([
            'https://api.hubspot.com/oauth/2026-09/token' => Http::sequence()
                ->push($grant + ['scopes' => ['crm.objects.companies.read'], 'hub_id' => 123456])
                ->push($grant + ['scopes' => ['oauth'], 'hub_id' => 123456]),
            'https://api.hubspot.com/oauth/2026-09/token/introspect' => static function () use ($actor) {
                DB::table('memberships')->where('id', $actor->id)->update(['status' => 'suspended']);

                return Http::response(['hub_id' => 123456, 'active' => true, 'client_id' => 'synthetic-hubspot-client', 'scopes' => ['oauth'], 'token_use' => 'access_token']);
            },
        ]);
        [$path, $session] = $this->begin($owner, $base);
        $this->withCookie((string) config('session.cookie'), $session)->get($path)->assertRedirect("/work/{$org->slug}/integrations");
        $this->assertDatabaseHas('hubspot_connections', ['organization_id' => $org->id, 'refresh_token' => null, 'subject' => null]);
        Http::assertSentCount(1);

        [$path, $session] = $this->begin($owner, $base);
        $this->withCookie((string) config('session.cookie'), $session)->get($path)->assertNotFound();
        $this->assertDatabaseHas('hubspot_connections', ['organization_id' => $org->id, 'refresh_token' => null, 'subject' => null]);
        Http::assertSentCount(3);
    }

    public function test_active_grant_must_match_exact_hub_and_app_without_provider_details(): void
    {
        $this->configureHubSpot();
        Http::preventStrayRequests();
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Mismatch office', 'mismatch-office');
        $base = "/work/{$org->slug}/integrations/connections/hubspot";
        Http::fake([
            'https://api.hubspot.com/oauth/2026-09/token' => Http::response([
                'access_token' => 'fixture-access', 'refresh_token' => 'fixture-refresh',
                'expires_in' => 1800, 'token_type' => 'bearer', 'scopes' => ['oauth'], 'hub_id' => 123456,
            ]),
            'https://api.hubspot.com/oauth/2026-09/token/introspect' => Http::sequence()
                ->push(['active' => true, 'hub_id' => 234567, 'client_id' => 'synthetic-hubspot-client', 'scopes' => ['oauth'], 'token_use' => 'access_token'])
                ->push(['active' => true, 'hub_id' => 123456, 'client_id' => 'different-client', 'scopes' => ['oauth'], 'token_use' => 'access_token']),
        ]);

        foreach ([234567, 123456] as $externalId) {
            [$path, $session] = $this->begin($owner, $base);
            $this->withCookie((string) config('session.cookie'), $session)->get($path)
                ->assertRedirect("/work/{$org->slug}/integrations")->assertDontSee((string) $externalId);
            $this->getJson($base)->assertOk()->assertJsonPath('state', 'disconnected')->assertJsonPath('displayName', null);
            $this->assertDatabaseHas('hubspot_connections', ['organization_id' => $org->id, 'refresh_token' => null, 'subject' => null]);
        }
        Http::assertSentCount(4);
    }

    private function configureHubSpot(): void
    {
        config([
            'app.url' => 'https://workspace.example.test',
            'integrations-hubspot.client_id' => 'synthetic-hubspot-client',
            'integrations-hubspot.client_secret' => 'synthetic-config-secret',
            'integrations-hubspot.redirect_uri' => 'https://workspace.example.test/integrations/connections/hubspot/callback',
        ]);
    }

    /** @return array{string, string} */
    private function begin(User $owner, string $base): array
    {
        $reply = $this->actingAs($owner)->postJson($base.'/connect')->assertOk();
        $url = $reply->json('authorizationUrl');
        $this->assertIsString($url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertIsString($query['state']);
        $cookie = $reply->getCookie((string) config('session.cookie'));
        $this->assertNotNull($cookie);

        return ['/integrations/connections/hubspot/callback?'.http_build_query([
            'state' => $query['state'], 'code' => 'synthetic-code',
        ]), $cookie->getValue()];
    }

    public function test_unconfigured_setup_never_creates_oauth_redirect_or_sends_http(): void
    {
        config(['integrations-hubspot.client_id' => null, 'integrations-hubspot.client_secret' => null]);
        Http::preventStrayRequests();
        Http::fake();
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'No setup', 'no-setup');
        $base = "/work/{$org->slug}/integrations/connections/hubspot";
        $this->actingAs($owner)->getJson($base)->assertOk()->assertJsonPath('state', 'not_configured');
        $this->postJson($base.'/connect')->assertConflict();
        Http::assertNothingSent();
    }
}
