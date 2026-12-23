<?php

namespace Modules\Integrations\Tests\Feature;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Integrations\Services\Google\PersonalGoogleCalendarConnections;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class PersonalGoogleCalendarConnectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_consent_is_personal_narrow_replay_safe_and_encrypted(): void
    {
        config([
            'app.url' => 'https://workspace.example.test',
            'integrations-google-calendar.client_id' => 'synthetic-calendar-client',
            'integrations-google-calendar.client_secret' => 'synthetic-secret',
            'integrations-google-calendar.redirect_uri' => 'https://workspace.example.test/integrations/connections/google-calendar/callback',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'fixture-access', 'refresh_token' => 'fixture-refresh', 'expires_in' => 3600, 'token_type' => 'Bearer', 'scope' => 'openid https://www.googleapis.com/auth/userinfo.email https://www.googleapis.com/auth/calendar.app.created']),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(['sub' => 'stable-calendar-subject', 'email' => 'calendar@example.test', 'email_verified' => true]),
        ]);
        $dir = app(OrganizationProvisioning::class);
        $owner = User::factory()->create();
        $org = $dir->bootstrap($owner, 'Calendar office', 'calendar-office');
        $other = $dir->bootstrap($owner, 'Other office', 'other-calendar-office');
        $ownerMember = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        $ordinary = User::factory()->create();
        $dir->addMember($org, $ordinary, 'Ordinary', 'member', $ownerMember);
        $service = app(PersonalGoogleCalendarConnections::class);
        $url = $service->start($org, $ordinary, 'session-one');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertIsString($query['state']);
        $this->assertSame('openid email https://www.googleapis.com/auth/calendar.app.created', $query['scope']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertArrayNotHasKey('client_secret', $query);
        foreach ([[$org, $owner, 'session-one'], [$org, $ordinary, 'wrong-session'], [$other, $ordinary, 'session-one']] as [$scope, $user, $session]) {
            try {
                $service->complete($scope, $user, $session, $query['state'], 'code', 'https://accounts.google.com');
                $this->fail('Wrong actor/session/scope claimed consent.');
            } catch (HttpException $e) {
                $this->assertContains($e->getStatusCode(), [403, 404]);
            }
        }
        Http::assertNothingSent();
        $this->assertTrue($service->complete($org, $ordinary, 'session-one', $query['state'], 'code', 'https://accounts.google.com'));
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://oauth2.googleapis.com/token' && strlen((string) $request['code_verifier']) >= 43);
        Http::assertSentCount(2);
        $this->assertSame('connected', $service->status($org, $ordinary)['state']);
        $this->assertSame('disconnected', $service->status($org, $owner)['state']);
        $this->assertSame('disconnected', $service->status($other, $owner)['state']);
        $row = DB::table('personal_google_calendar_connections')->where('organization_id', $org->id)->sole();
        $this->assertStringNotContainsString('fixture-refresh', (string) $row->refresh_token);
        $this->assertStringNotContainsString('fixture-access', (string) $row->access_token);
        $status = json_encode($service->status($org, $ordinary), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('stable-calendar-subject', $status);
        $this->assertStringNotContainsString('fixture-refresh', $status);
        try {
            $service->complete($org, $ordinary, 'session-one', $query['state'], 'code', 'https://accounts.google.com');
            $this->fail('Replayed consent.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        $service->disconnect($org, $ordinary);
        $this->assertSame('disconnected', $service->status($org, $ordinary)['state']);
        $this->assertDatabaseHas('personal_google_calendar_connections', ['organization_id' => $org->id, 'refresh_token' => null, 'access_token' => null, 'subject' => null]);
        $this->assertDatabaseCount('google_drive_connections', 0);
        Http::assertSentCount(2);
    }

    public function test_new_attempt_and_disconnect_invalidate_pending_and_in_flight_grants(): void
    {
        config([
            'app.url' => 'https://workspace.example.test',
            'integrations-google-calendar.client_id' => 'synthetic-calendar-client',
            'integrations-google-calendar.client_secret' => 'synthetic-secret',
            'integrations-google-calendar.redirect_uri' => 'https://workspace.example.test/integrations/connections/google-calendar/callback',
        ]);
        $user = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Race office', 'calendar-race');
        $service = app(PersonalGoogleCalendarConnections::class);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => function () use ($service, $org, $user) {
                $service->disconnect($org, $user);

                return Http::response(['access_token' => 'race-access', 'refresh_token' => 'race-refresh', 'expires_in' => 3600, 'token_type' => 'Bearer', 'scope' => 'openid email https://www.googleapis.com/auth/calendar.app.created']);
            },
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(['sub' => 'raced-account', 'email' => 'race@example.test', 'email_verified' => true]),
        ]);
        parse_str((string) parse_url($service->start($org, $user, 's'), PHP_URL_QUERY), $old);
        $this->assertIsString($old['state']);
        parse_str((string) parse_url($service->start($org, $user, 's'), PHP_URL_QUERY), $current);
        $this->assertIsString($current['state']);
        try {
            $service->complete($org, $user, 's', $old['state'], 'code', null);
            $this->fail('Superseded consent claimed.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        Http::assertNothingSent();
        try {
            $service->complete($org, $user, 's', $current['state'], 'code', null);
            $this->fail('Disconnected in-flight grant persisted.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
        $this->assertDatabaseHas('personal_google_calendar_connections', ['organization_id' => $org->id, 'access_token' => null, 'refresh_token' => null, 'verifier' => null]);
        Http::assertSentCount(1);
    }

    public function test_missing_config_or_overbroad_provider_grant_fails_closed(): void
    {
        config([
            'app.url' => 'https://workspace.example.test',
            'integrations-google-calendar.client_id' => 'shared-client',
            'integrations-google-calendar.client_secret' => 'synthetic-secret',
            'integrations-google-calendar.redirect_uri' => 'https://workspace.example.test/integrations/connections/google-calendar/callback',
            'integrations-google.client_id' => 'shared-client',
        ]);
        $user = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Scope office', 'calendar-scope');
        $service = app(PersonalGoogleCalendarConnections::class);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'wrong-scope', 'refresh_token' => 'wrong-refresh', 'expires_in' => 3600, 'token_type' => 'Bearer', 'scope' => 'openid email https://www.googleapis.com/auth/calendar.app.created https://www.googleapis.com/auth/drive.file']),
        ]);
        try {
            $service->start($org, $user, 'session');
            $this->fail('Reused Drive client.');
        } catch (HttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertDatabaseCount('personal_google_calendar_connections', 0);
        config(['integrations-google-calendar.client_id' => 'separate-calendar-client']);
        parse_str((string) parse_url($service->start($org, $user, 'session'), PHP_URL_QUERY), $query);
        $this->assertIsString($query['state']);
        $this->assertFalse($service->complete($org, $user, 'session', $query['state'], 'code', 'https://accounts.google.com'));
        $this->assertDatabaseHas('personal_google_calendar_connections', ['organization_id' => $org->id, 'access_token' => null, 'refresh_token' => null, 'verifier' => null]);
        Http::assertSentCount(1);
    }

    public function test_consent_callback_and_refresh_reuse_are_bound_to_the_exact_calendar_client(): void
    {
        $this->configureCalendar();
        $user = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Binding office', 'calendar-binding');
        $service = app(PersonalGoogleCalendarConnections::class);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::sequence()
                ->push($this->grant('fixture-refresh'))->push($this->grant(null))->push($this->grant('new-client-refresh')),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(['sub' => 'same-provider-account', 'email' => 'calendar@example.test', 'email_verified' => true]),
        ]);
        $old = $this->state($service->start($org, $user, 'session'));
        try {
            $service->complete($org, $user, 'session', $old, 'code', 'https://workspace.example.test');
            $this->fail('Wrong issuer accepted.');
        } catch (HttpException $error) {
            $this->assertSame(404, $error->getStatusCode());
        }
        Http::assertNothingSent();
        $this->assertTrue($service->complete($org, $user, 'session', $old, 'code', 'https://accounts.google.com'));
        $attempt = $this->state($service->start($org, $user, 'session'));
        config(['integrations-google-calendar.client_id' => 'rotated-calendar-client']);
        $this->assertSame('reauthorization_required', $service->status($org, $user)['state']);
        try {
            $service->complete($org, $user, 'session', $attempt, 'code', null);
            $this->fail('Consent started under a different client was claimed.');
        } catch (HttpException $error) {
            $this->assertSame(404, $error->getStatusCode());
        }
        Http::assertSentCount(2);
        $retry = $this->state($service->start($org, $user, 'session'));
        $this->assertFalse($service->complete($org, $user, 'session', $retry, 'code', null), 'Old client refresh token must never satisfy new client consent.');
        $this->assertSame('reauthorization_required', $service->status($org, $user)['state']);
        $retry = $this->state($service->start($org, $user, 'session'));
        $this->assertTrue($service->complete($org, $user, 'session', $retry, 'code', null));
        $this->assertSame('connected', $service->status($org, $user)['state']);
    }

    public function test_fresh_membership_is_required_before_using_an_in_flight_grant(): void
    {
        $this->configureCalendar();
        $user = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Revocation office', 'calendar-revocation');
        $service = app(PersonalGoogleCalendarConnections::class);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => function () use ($org, $user) {
                Membership::query()->where('organization_id', $org->id)->where('user_id', $user->id)->update(['status' => 'suspended']);

                return Http::response($this->grant('unused-refresh'));
            },
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(['sub' => 'revoked-identity', 'email' => 'calendar@example.test', 'email_verified' => true]),
        ]);
        $state = $this->state($service->start($org, $user, 'session'));
        try {
            $service->complete($org, $user, 'session', $state, 'code', null);
            $this->fail('Consent persisted after membership revocation.');
        } catch (HttpException $error) {
            $this->assertSame(404, $error->getStatusCode());
        }
        Http::assertSentCount(1);
        $this->assertDatabaseHas('personal_google_calendar_connections', ['organization_id' => $org->id, 'subject' => null, 'access_token' => null, 'refresh_token' => null, 'verifier' => null]);
    }

    public function test_reconfigured_client_cannot_use_an_in_flight_token(): void
    {
        $this->configureCalendar();
        $user = User::factory()->create();
        $org = app(OrganizationProvisioning::class)->bootstrap($user, 'Rotation office', 'calendar-rotation');
        $service = app(PersonalGoogleCalendarConnections::class);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => function () {
                config(['integrations-google-calendar.client_secret' => 'changed-secret']);

                return Http::response($this->grant('unused-refresh'));
            },
        ]);
        $state = $this->state($service->start($org, $user, 'session'));
        try {
            $service->complete($org, $user, 'session', $state, 'code', null);
            $this->fail('A grant exchanged under stale configuration was used.');
        } catch (HttpException $error) {
            $this->assertSame(404, $error->getStatusCode());
        }
        Http::assertSentCount(1);
        $this->assertDatabaseHas('personal_google_calendar_connections', ['organization_id' => $org->id, 'subject' => null, 'access_token' => null, 'refresh_token' => null, 'grant_client_binding' => null]);
    }

    private function configureCalendar(): void
    {
        config([
            'app.url' => 'https://workspace.example.test',
            'integrations-google-calendar.client_id' => 'synthetic-calendar-client',
            'integrations-google-calendar.client_secret' => 'synthetic-secret',
            'integrations-google-calendar.redirect_uri' => 'https://workspace.example.test/integrations/connections/google-calendar/callback',
        ]);
    }

    private function state(string $url): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertIsString($query['state']);

        return $query['state'];
    }

    /** @return array<string,mixed> */
    private function grant(?string $refresh): array
    {
        return ['access_token' => 'fixture-access', 'refresh_token' => $refresh, 'expires_in' => 3600, 'token_type' => 'Bearer', 'scope' => 'openid email https://www.googleapis.com/auth/calendar.app.created'];
    }
}
