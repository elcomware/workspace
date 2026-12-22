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

final class GoogleDriveConnectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_google_connection_is_explicit_verified_encrypted_replay_safe_and_workspace_scoped(): void
    {
        config([
            'app.url' => 'https://workspace.example.test',
            'integrations-google.client_id' => 'synthetic-project.apps.googleusercontent.com',
            'integrations-google.client_secret' => 'synthetic-config-secret',
            'integrations-google.redirect_uri' => 'https://workspace.example.test/integrations/connections/google/callback',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fixture-access-never-projected', 'refresh_token' => 'fixture-refresh-never-projected',
                'expires_in' => 3600, 'token_type' => 'Bearer', 'scope' => 'openid https://www.googleapis.com/auth/userinfo.email https://www.googleapis.com/auth/drive.file',
            ]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'fixture-stable-subject', 'email' => 'office-drive@example.test', 'email_verified' => true,
            ]),
        ]);
        $dir = app(OrganizationProvisioning::class);
        $owner = User::factory()->create();
        $org = $dir->bootstrap($owner, 'North office', 'north-office');
        $other = $dir->bootstrap($owner, 'South office', 'south-office');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        $ordinary = User::factory()->create();
        $dir->addMember($org, $ordinary, 'Ordinary', 'member', $actor);
        $base = "/work/{$org->slug}/integrations/connections/google";
        $elsewhere = "/work/{$other->slug}/integrations/connections/google";
        $callback = '/integrations/connections/google/callback';

        $this->actingAs($ordinary)->getJson($base)->assertForbidden();
        $this->postJson($base.'/connect')->assertForbidden();
        $this->actingAs($owner)->getJson($base)->assertOk()->assertJsonPath('state', 'disconnected');
        $response = $this->postJson($base.'/connect')->assertOk();
        $start = $response->json('authorizationUrl');
        $session = $response->getCookie((string) config('session.cookie'))->getValue();
        $this->assertNotNull($session);
        $this->withCookie((string) config('session.cookie'), $session);
        $this->assertIsString($start);
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $start);
        parse_str((string) parse_url($start, PHP_URL_QUERY), $query);
        $this->assertSame('openid email https://www.googleapis.com/auth/drive.file', $query['scope']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertArrayNotHasKey('client_secret', $query);
        $this->assertIsString($query['state']);
        $link = $callback.'?'.http_build_query(['state' => $query['state'], 'code' => 'synthetic-code', 'iss' => 'https://accounts.google.com']);
        $this->actingAs($ordinary)->get($link)->assertNotFound();
        Http::assertNothingSent();
        $this->actingAs($owner)->get($link)->assertRedirect("/work/{$org->slug}/integrations?provider=google");
        Http::assertSent(fn (Request $r): bool => $r->url() === 'https://oauth2.googleapis.com/token'
            && $r['code'] === 'synthetic-code' && is_string($r['code_verifier']) && strlen($r['code_verifier']) >= 43);
        $this->get($link)->assertNotFound();
        Http::assertSentCount(2);
        $this->getJson($base)->assertOk()->assertJsonPath('displayName', 'office-drive@example.test')->assertJsonPath('state', 'connected')
            ->assertDontSee('fixture-refresh-never-projected')->assertDontSee('fixture-stable-subject');
        $serialized = (string) DB::table('google_drive_connections')->where('organization_id', $org->id)->value('refresh_token');
        $this->assertNotSame('', $serialized);
        $this->assertStringNotContainsString('fixture-refresh-never-projected', $serialized);
        $this->getJson($elsewhere)->assertOk()->assertJsonPath('state', 'disconnected');
        $this->deleteJson($base)->assertOk()->assertJsonPath('state', 'disconnected');
        $this->assertDatabaseHas('google_drive_connections', ['organization_id' => $org->id, 'refresh_token' => null, 'access_token' => null]);
        Http::assertSentCount(2);
    }

    public function test_detach_supersedes_pending_attempt_and_wrong_browser_cannot_claim_it(): void
    {
        $this->configureGoogle();
        Http::preventStrayRequests();
        Http::fake();
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'North office', 'pending-office');
        $base = "/work/{$org->slug}/integrations/connections/google";

        [$path, $session] = $this->begin($owner, $base);
        $this->withCookie((string) config('session.cookie'), str_repeat('b', 40))->get($path)
            ->assertNotFound()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->withCookie((string) config('session.cookie'), $session)->deleteJson($base)->assertOk();
        $this->get($path)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_granular_consent_and_withdrawn_workspace_role_fail_closed(): void
    {
        $this->configureGoogle();
        Http::preventStrayRequests();
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Consent office', 'consent-office');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        $base = "/work/{$org->slug}/integrations/connections/google";
        $grant = [
            'access_token' => 'synthetic-access', 'refresh_token' => 'synthetic-refresh',
            'expires_in' => 3600, 'token_type' => 'Bearer',
        ];
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::sequence()
                ->push($grant + ['scope' => 'openid email'])
                ->push($grant + ['scope' => 'openid email https://www.googleapis.com/auth/drive.file https://www.googleapis.com/auth/drive'])
                ->push($grant + ['scope' => 'openid email https://www.googleapis.com/auth/drive.file']),
            'https://openidconnect.googleapis.com/v1/userinfo' => static function () use ($actor) {
                DB::table('memberships')->where('id', $actor->id)->update(['status' => 'suspended']);

                return Http::response(['sub' => 'fixture-subject', 'email' => 'synthetic@example.test', 'email_verified' => true]);
            },
        ]);
        [$path, $session] = $this->begin($owner, $base);
        $this->withCookie((string) config('session.cookie'), $session)->get($path)->assertRedirect("/work/{$org->slug}/integrations?provider=google");
        $this->assertDatabaseHas('google_drive_connections', ['organization_id' => $org->id, 'refresh_token' => null, 'subject' => null]);
        Http::assertSentCount(1);

        [$path, $session] = $this->begin($owner, $base);
        $this->withCookie((string) config('session.cookie'), $session)->get($path)->assertRedirect("/work/{$org->slug}/integrations?provider=google");
        $this->assertDatabaseHas('google_drive_connections', ['organization_id' => $org->id, 'refresh_token' => null, 'subject' => null]);
        Http::assertSentCount(2);

        [$path, $session] = $this->begin($owner, $base);
        $this->withCookie((string) config('session.cookie'), $session)->get($path)->assertNotFound();
        $this->assertDatabaseHas('google_drive_connections', ['organization_id' => $org->id, 'refresh_token' => null, 'subject' => null]);
        Http::assertSentCount(4);
    }

    private function configureGoogle(): void
    {
        config([
            'app.url' => 'https://workspace.example.test',
            'integrations-google.client_id' => 'synthetic-project.apps.googleusercontent.com',
            'integrations-google.client_secret' => 'synthetic-config-secret',
            'integrations-google.redirect_uri' => 'https://workspace.example.test/integrations/connections/google/callback',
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

        return ['/integrations/connections/google/callback?'.http_build_query([
            'state' => $query['state'], 'code' => 'synthetic-code', 'iss' => 'https://accounts.google.com',
        ]), $cookie->getValue()];
    }

    public function test_unconfigured_setup_never_creates_oauth_redirect_or_sends_http(): void
    {
        config(['integrations-google.client_id' => null, 'integrations-google.client_secret' => null]);
        Http::preventStrayRequests();
        Http::fake();
        $owner = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'No setup', 'no-setup');
        $base = "/work/{$org->slug}/integrations/connections/google";
        $this->actingAs($owner)->getJson($base)->assertOk()->assertJsonPath('state', 'not_configured');
        $this->postJson($base.'/connect')->assertConflict();
        Http::assertNothingSent();
    }
}
