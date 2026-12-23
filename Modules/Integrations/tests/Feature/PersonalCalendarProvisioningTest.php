<?php

namespace Modules\Integrations\Tests\Feature;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use LogicException;
use Modules\Integrations\Models\PersonalCalendarProvision;
use Modules\Integrations\Models\PersonalGoogleCalendarConnection;
use Modules\Integrations\Services\Google\CalendarTransportReceipt;
use Modules\Integrations\Services\Google\CalendarTransportState;
use Modules\Integrations\Services\Google\PersonalCalendarProvisioning;
use Modules\Integrations\Services\Google\PersonalGoogleCalendarConnections;
use Modules\Integrations\Services\Google\PersonalGoogleCalendarOAuth;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class PersonalCalendarProvisioningTest extends TestCase
{
    private User $owner;

    private Organization $org;

    private PersonalCalendarProvisioning $service;

    private PersonalGoogleCalendarConnections $consent;

    protected function setUp(): void
    {
        parent::setUp();
        // Outermost commit semantics require a dedicated disposable database, not a transaction wrapper.
        self::assertSame(0, Artisan::call('migrate:fresh'));
        config([
            'app.url' => 'https://workspace.example.test',
            'integrations-google-calendar.client_id' => 'fixture-provision-client',
            'integrations-google-calendar.client_secret' => 'fixture-provision-secret',
            'integrations-google-calendar.redirect_uri' => 'https://workspace.example.test/integrations/connections/google-calendar/callback',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fake-provision-access',
                'refresh_token' => 'fake-provision-refresh',
                'expires_in' => 3600,
                'token_type' => 'Bearer',
                'scope' => 'openid https://www.googleapis.com/auth/userinfo.email https://www.googleapis.com/auth/calendar.app.created',
            ]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'fixture-provision-subject', 'email' => 'calendar@example.test', 'email_verified' => true,
            ]),
        ]);
        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $this->org = app(OrganizationProvisioning::class)->bootstrap($this->owner, 'Calendar provision fixture', 'calendar-provision-fixture');
        $this->service = app(PersonalCalendarProvisioning::class);
        $this->consent = app(PersonalGoogleCalendarConnections::class);
    }

    public function test_only_explicit_current_owner_opt_in_creates_a_single_ready_provision(): void
    {
        $generation = $this->connect();
        $this->assertDatabaseCount('personal_calendar_provisions', 0);
        $stranger = User::factory()->create();
        $this->rejects(404, fn () => $this->service->request($this->org, $stranger, $generation));
        $this->rejects(409, fn () => $this->service->request($this->org, $this->owner, $generation + 1));
        $first = $this->service->request($this->org, $this->owner, $generation);
        self::assertSame('ready', $first['state']);
        self::assertSame($first, $this->service->request($this->org, $this->owner, $generation));
        $this->assertDatabaseCount('personal_calendar_provisions', 1);
        self::assertNull(PersonalCalendarProvision::query()->sole()->attempt_digest);
        Http::assertSentCount(2);
    }

    public function test_begin_and_dispatch_are_outermost_single_use_transitions_and_finish_cannot_repoint(): void
    {
        $generation = $this->connect();
        $id = $this->service->request($this->org, $this->owner, $generation)['id'];
        $this->rejectsNested(fn () => $this->service->begin($this->org, $this->owner, $generation, $id));
        self::assertSame('ready', PersonalCalendarProvision::query()->findOrFail($id)->state);

        $capability = $this->service->begin($this->org, $this->owner, $generation, $id);
        $row = PersonalCalendarProvision::query()->findOrFail($id);
        self::assertSame(hash('sha256', $capability), $row->attempt_digest);
        self::assertNotSame($capability, $row->attempt_digest);
        self::assertArrayNotHasKey('attempt_digest', $row->toArray());
        $this->rejects(409, fn () => $this->service->begin($this->org, $this->owner, $generation, $id));
        $this->rejects(404, fn () => $this->service->authorizeDispatch($this->org, $this->owner, $generation, $id, str_repeat('0', 64)));

        $receipt = new CalendarTransportReceipt(CalendarTransportState::Confirmed, calendarId: 'fixture@group.calendar.google.com');
        $this->rejects(409, fn () => $this->service->finish($this->org, $this->owner, $generation, $id, $capability, $receipt));
        $this->rejectsNested(fn () => $this->service->authorizeDispatch($this->org, $this->owner, $generation, $id, $capability));
        self::assertNull(PersonalCalendarProvision::query()->findOrFail($id)->dispatched_at);

        $this->service->authorizeDispatch($this->org, $this->owner, $generation, $id, $capability);
        $this->rejects(409, fn () => $this->service->authorizeDispatch($this->org, $this->owner, $generation, $id, $capability));
        self::assertSame('confirmed', $this->service->finish($this->org, $this->owner, $generation, $id, $capability, $receipt));
        $this->rejects(409, fn () => $this->service->finish($this->org, $this->owner, $generation, $id, $capability,
            new CalendarTransportReceipt(CalendarTransportState::Confirmed, calendarId: 'different@group.calendar.google.com')));
        $verified = PersonalCalendarProvision::query()->findOrFail($id);
        self::assertSame('fixture@group.calendar.google.com', $verified->provider_calendar_id);
        self::assertArrayNotHasKey('provider_calendar_id', $verified->toArray());
        Http::assertSentCount(2);
    }

    public function test_disconnected_dispatched_claim_rejects_late_result_and_reconnect_cannot_recycle(): void
    {
        $generation = $this->connect();
        $id = $this->service->request($this->org, $this->owner, $generation)['id'];
        $capability = $this->service->begin($this->org, $this->owner, $generation, $id);
        $this->service->authorizeDispatch($this->org, $this->owner, $generation, $id, $capability);
        $this->consent->disconnect($this->org, $this->owner);
        $this->assertDatabaseHas('personal_calendar_provisions', ['id' => $id, 'state' => 'invalidated', 'provider_calendar_id' => null]);
        self::assertNull(PersonalGoogleCalendarConnection::query()->sole()->refresh_token);
        $this->rejects(409, fn () => $this->service->finish($this->org, $this->owner, $generation, $id, $capability,
            new CalendarTransportReceipt(CalendarTransportState::Confirmed, calendarId: 'fixture@group.calendar.google.com')));
        $new = $this->connect();
        self::assertGreaterThan($generation, $new);
        $this->rejects(409, fn () => $this->service->request($this->org, $this->owner, $new));
        $this->assertDatabaseCount('personal_calendar_provisions', 1);
        $this->assertDatabaseHas('personal_calendar_provisions', ['id' => $id, 'state' => 'invalidated', 'provider_calendar_id' => null]);
        Http::assertSentCount(4);
    }

    public function test_ambiguous_receipt_is_quarantined_and_never_authorizes_second_post(): void
    {
        $generation = $this->connect();
        $id = $this->service->request($this->org, $this->owner, $generation)['id'];
        $capability = $this->service->begin($this->org, $this->owner, $generation, $id);
        $this->service->authorizeDispatch($this->org, $this->owner, $generation, $id, $capability);
        self::assertSame('needs_review', $this->service->finish($this->org, $this->owner, $generation, $id, $capability,
            new CalendarTransportReceipt(CalendarTransportState::Uncertain)));
        $this->rejects(409, fn () => $this->service->request($this->org, $this->owner, $generation));
        $this->rejects(409, fn () => $this->service->begin($this->org, $this->owner, $generation, $id));
        $this->rejects(409, fn () => $this->service->authorizeDispatch($this->org, $this->owner, $generation, $id, $capability));
        $this->assertDatabaseHas('personal_calendar_provisions', ['id' => $id, 'state' => 'needs_review', 'provider_calendar_id' => null]);
        Http::assertSentCount(2);
    }

    public function test_expired_unfinished_claim_and_client_rotation_cannot_reopen_dispatch(): void
    {
        $generation = $this->connect();
        $id = $this->service->request($this->org, $this->owner, $generation)['id'];
        $capability = $this->service->begin($this->org, $this->owner, $generation, $id);
        $this->travel(61)->seconds();
        $this->rejects(409, fn () => $this->service->authorizeDispatch($this->org, $this->owner, $generation, $id, $capability));
        $this->rejects(409, fn () => $this->service->begin($this->org, $this->owner, $generation, $id));
        $this->travelBack();
        config(['integrations-google-calendar.client_id' => 'rotated-fixture-client']);
        $this->rejects(409, fn () => $this->service->authorizeDispatch($this->org, $this->owner, $generation, $id, $capability));
        $this->assertDatabaseHas('personal_calendar_provisions', ['id' => $id, 'state' => 'sending', 'dispatched_at' => null]);
        Http::assertSentCount(2);
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    private function connect(): int
    {
        $url = $this->consent->start($this->org, $this->owner, 'fixture-provision-session');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $state);
        self::assertIsString($state['state']);
        self::assertTrue($this->consent->complete($this->org, $this->owner, 'fixture-provision-session', $state['state'],
            'fake-code', PersonalGoogleCalendarOAuth::ISSUER));

        return PersonalGoogleCalendarConnection::query()->where('organization_id', $this->org->id)->sole()->generation;
    }

    private function rejects(int $status, callable $action): void
    {
        try {
            $action();
            $this->fail('Expected calendar claim refusal.');
        } catch (HttpException $exception) {
            self::assertSame($status, $exception->getStatusCode());
        }
    }

    private function rejectsNested(callable $action): void
    {
        try {
            DB::transaction(fn () => $action());
            $this->fail('A nested transaction must not mint an irrevocable capability.');
        } catch (LogicException $exception) {
            self::assertSame('Calendar provisioning capability requires an outermost commit.', $exception->getMessage());
        }
    }
}
