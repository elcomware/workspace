<?php

namespace Modules\Integrations\Tests\Feature;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Delivery\Services\PersonalWork\PersonalTodos;
use Modules\Delivery\Services\PersonalWork\RecurrenceRule;
use Modules\Integrations\Models\PersonalGoogleCalendarConnection;
use Modules\Integrations\Services\Google\CalendarTransportReceipt;
use Modules\Integrations\Services\Google\CalendarTransportState;
use Modules\Integrations\Services\Google\DeliverPersonalCalendarEvent;
use Modules\Integrations\Services\Google\EnqueuePersonalCalendarOccurrence;
use Modules\Integrations\Services\Google\PersonalCalendarProvisioning;
use Modules\Integrations\Services\Google\PersonalGoogleCalendarConnections;
use Modules\Integrations\Services\Google\PersonalGoogleCalendarOAuth;
use Modules\Integrations\Services\Google\StagePersonalCalendarEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class PersonalCalendarDeliveryTest extends TestCase
{
    private const string CALENDAR = 'worker-fixture@group.calendar.google.com';

    private Organization $org;

    private User $owner;

    private Membership $membership;

    private PersonalGoogleCalendarConnections $consent;

    private int $generation;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame(0, Artisan::call('migrate:fresh'));
        config([
            'app.url' => 'https://workspace.example.test',
            'integrations-google-calendar.client_id' => 'fixture-worker-client',
            'integrations-google-calendar.client_secret' => 'fixture-worker-secret',
            'integrations-google-calendar.redirect_uri' => 'https://workspace.example.test/integrations/connections/google-calendar/callback',
            'integrations-google-calendar.event_namespace' => 'fixture-calendar-worker-namespace',
        ]);
        Http::preventStrayRequests();
        $this->owner = User::factory()->create(['email_verified_at' => now()]);
        $this->org = app(OrganizationProvisioning::class)->bootstrap($this->owner, 'Calendar worker fixture', 'calendar-worker-fixture');
        $this->membership = Membership::query()->where(['organization_id' => $this->org->id, 'user_id' => $this->owner->id])->sole();
        $this->consent = app(PersonalGoogleCalendarConnections::class);
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_refresh_rotation_owned_insert_and_exact_marker_etag_are_persisted(): void
    {
        $this->connect(new CalendarTransportReceipt(CalendarTransportState::Confirmed, calendarId: self::CALENDAR), expireAccess: true);
        $occ = $this->occurrence();
        $job = $this->stage($occ['id'], 1);
        Http::fake([$this->events().'?*' => function (Request $request) {
            self::assertSame('POST', $request->method());
            self::assertTrue($request->hasHeader('Authorization', 'Bearer refreshed-worker-access'));
            self::assertSame('Workspace task', $request['summary']);
            self::assertArrayNotHasKey('description', $request->data());

            return Http::response($request->data() + ['etag' => '"event-v1"']);
        }]);

        self::assertSame(CalendarTransportState::Confirmed, $this->deliver($job));
        $this->assertDatabaseHas('personal_calendar_outbox', ['id' => $job, 'state' => 'delivered', 'lease_digest' => null]);
        $map = DB::table('personal_calendar_event_maps')->sole();
        self::assertSame('"event-v1"', $map->last_etag);
        self::assertSame(1, (int) $map->confirmed_version);
        self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $map->owner_marker);
        self::assertSame('refresh-rotated', PersonalGoogleCalendarConnection::query()->sole()->refresh_token);
        Http::assertSentCount(2);
        $this->rejects(409, fn () => $this->deliver($job));
        Http::assertSentCount(2);
    }

    public function test_revocation_after_get_fences_patch_before_provider_call(): void
    {
        $this->connect(new CalendarTransportReceipt(CalendarTransportState::Confirmed, calendarId: self::CALENDAR));
        $occ = $this->occurrence();
        $job = $this->stage($occ['id'], 1);
        Http::fake([$this->events().'?*' => fn (Request $request) => Http::response($request->data() + ['etag' => '"event-v1"'])]);
        self::assertSame(CalendarTransportState::Confirmed, $this->deliver($job));

        app(PersonalTodos::class)->editOccurrence($this->org, $this->membership, $occ['id'], 1, 'Changed private title', now('UTC')->addDay()->toDateString());
        $next = $this->stage($occ['id'], 2);
        $map = DB::table('personal_calendar_event_maps')->sole();
        Http::fake([$this->events().'/'.$map->event_id.'?*' => function (Request $request) use ($map, $occ) {
            self::assertSame('GET', $request->method());
            $this->consent->disconnect($this->org, $this->owner);

            return Http::response([
                'id' => $map->event_id, 'etag' => '"event-v1"', 'summary' => 'Workspace task',
                'start' => ['date' => $occ['due_on']], 'end' => ['date' => now('UTC')->addDay()->toDateString()],
                'extendedProperties' => ['private' => ['ecOriginV1' => $map->owner_marker]],
            ]);
        }]);

        $this->rejects(409, fn () => $this->deliver($next));
        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'PATCH');
        $this->assertDatabaseHas('personal_calendar_outbox', ['id' => $next, 'state' => 'cancelled']);
        $this->assertDatabaseHas('personal_calendar_event_maps', ['id' => $map->id, 'confirmed_version' => 1, 'last_etag' => '"event-v1"']);
    }

    public function test_unconfirmed_destination_cannot_dispatch_and_job_remains_pending(): void
    {
        $this->connect(new CalendarTransportReceipt(CalendarTransportState::NeedsReview));
        $occ = $this->occurrence();
        $job = $this->stage($occ['id'], 1);
        $this->rejects(409, fn () => $this->deliver($job));
        Http::assertSentCount(2);
        $this->assertDatabaseHas('personal_calendar_outbox', ['id' => $job, 'state' => 'pending', 'lease_digest' => null]);
    }

    public function test_another_event_cannot_dispatch_while_a_connection_has_a_running_lease(): void
    {
        $this->connect(new CalendarTransportReceipt(CalendarTransportState::Confirmed, calendarId: self::CALENDAR));
        $first = $this->occurrence();
        $second = $this->occurrence();
        $firstJob = $this->stage($first['id'], 1);
        $secondJob = $this->stage($second['id'], 1);
        Http::fake([$this->events().'?*' => function (Request $request) use ($firstJob, $secondJob) {
            $this->assertDatabaseHas('personal_calendar_outbox', ['id' => $firstJob, 'state' => 'running']);
            $this->rejects(409, fn () => $this->deliver($secondJob));
            $this->assertDatabaseHas('personal_calendar_outbox', ['id' => $secondJob, 'state' => 'pending']);

            return Http::response($request->data() + ['etag' => '"single-flight"']);
        }]);
        self::assertSame(CalendarTransportState::Confirmed, $this->deliver($firstJob));
        Http::assertSentCount(1);
        $this->assertDatabaseHas('personal_calendar_outbox', ['id' => $firstJob, 'state' => 'delivered']);
        $this->assertDatabaseHas('personal_calendar_outbox', ['id' => $secondJob, 'state' => 'pending']);
    }

    public function test_expired_ambiguous_lease_is_not_replayed(): void
    {
        $this->connect(new CalendarTransportReceipt(CalendarTransportState::Confirmed, calendarId: self::CALENDAR));
        $occurrence = $this->occurrence();
        $job = $this->stage($occurrence['id'], 1);
        DB::table('personal_calendar_outbox')->where('id', $job)->update([
            'state' => 'running', 'lease_digest' => hash('sha256', 'synthetic-expired'), 'lease_expires_at' => now()->subMinute(),
        ]);
        Http::fake([]);
        $this->rejects(409, fn () => $this->deliver($job));
        Http::assertNothingSent();
        $this->assertDatabaseHas('personal_calendar_outbox', ['id' => $job, 'state' => 'running']);
    }

    public function test_explicit_calendar_queue_is_disabled_by_default_and_commits_atomically(): void
    {
        $this->connect(new CalendarTransportReceipt(CalendarTransportState::Confirmed, calendarId: self::CALENDAR));
        $occurrence = $this->occurrence();
        $enqueue = app(EnqueuePersonalCalendarOccurrence::class);
        $share = fn () => $enqueue->enqueue($this->org, $this->owner, $occurrence['id'], 1, $this->generation);
        $this->rejects(404, $share);
        self::assertSame(0, DB::table('personal_calendar_outbox')->count());
        self::assertSame(0, DB::table('jobs')->count());
        config(['integrations-google-calendar.enabled' => true]);
        DB::beginTransaction();
        try {
            $share();
            self::assertSame(1, DB::table('personal_calendar_outbox')->count());
            self::assertSame(1, DB::table('jobs')->count());
        } finally {
            DB::rollBack();
        }
        self::assertSame(0, DB::table('personal_calendar_outbox')->count());
        self::assertSame(0, DB::table('jobs')->count());

        $share();
        $job = DB::table('jobs')->sole();
        self::assertSame('personal-calendar', $job->queue);
        self::assertStringNotContainsString('Private fixture title', $job->payload);
        self::assertStringNotContainsString('fixture-worker-access', $job->payload);
        $outbox = DB::table('personal_calendar_outbox')->sole();
        config(['integrations-google-calendar.enabled' => false]);
        Http::fake([]);
        self::assertSame(0, Artisan::call('queue:work', ['connection' => 'personal_calendar_database', '--queue' => 'personal-calendar', '--once' => true]));
        Http::assertNothingSent();
        $this->assertDatabaseHas('personal_calendar_outbox', ['id' => $outbox->id, 'state' => 'pending']);
        self::assertSame(0, DB::table('jobs')->count());

        config(['integrations-google-calendar.enabled' => true]);
        $share();
        self::assertSame(1, DB::table('personal_calendar_outbox')->count());
        self::assertSame(1, DB::table('jobs')->count());
        Http::fake([$this->events().'?*' => fn (Request $request) => Http::response($request->data() + ['etag' => '"queued"'])]);
        self::assertSame(0, Artisan::call('queue:work', ['connection' => 'personal_calendar_database', '--queue' => 'personal-calendar', '--once' => true]));
        Http::assertSentCount(1);
        $this->assertDatabaseHas('personal_calendar_outbox', ['id' => $outbox->id, 'state' => 'delivered']);
        self::assertSame(0, DB::table('jobs')->count());
    }

    public function test_activation_changed_during_reconciliation_prevents_followup_mutation(): void
    {
        $this->connect(new CalendarTransportReceipt(CalendarTransportState::Confirmed, calendarId: self::CALENDAR));
        $occ = $this->occurrence();
        $first = $this->stage($occ['id'], 1);
        Http::fake([$this->events().'?*' => fn (Request $request) => Http::response($request->data() + ['etag' => '"event-v1"'])]);
        self::assertSame(CalendarTransportState::Confirmed, $this->deliver($first));

        app(PersonalTodos::class)->editOccurrence($this->org, $this->membership, $occ['id'], 1, 'Changed private title', now('UTC')->addDay()->toDateString());
        config(['integrations-google-calendar.enabled' => true]);
        app(EnqueuePersonalCalendarOccurrence::class)->enqueue($this->org, $this->owner, $occ['id'], 2, $this->generation);
        $map = DB::table('personal_calendar_event_maps')->sole();
        Http::fake([$this->events().'/'.$map->event_id.'?*' => function (Request $request) use ($map, $occ) {
            self::assertSame('GET', $request->method());
            config(['integrations-google-calendar.enabled' => false]);

            return Http::response([
                'id' => $map->event_id, 'etag' => '"event-v1"', 'summary' => 'Workspace task',
                'start' => ['date' => $occ['due_on']], 'end' => ['date' => now('UTC')->addDay()->toDateString()],
                'extendedProperties' => ['private' => ['ecOriginV1' => $map->owner_marker]],
            ]);
        }]);

        self::assertSame(0, Artisan::call('queue:work', ['connection' => 'personal_calendar_database', '--queue' => 'personal-calendar', '--once' => true]));
        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'PATCH');
        $this->assertDatabaseHas('personal_calendar_event_maps', ['id' => $map->id, 'confirmed_version' => 1, 'last_etag' => '"event-v1"']);
        $this->assertDatabaseHas('personal_calendar_outbox', ['map_id' => $map->id, 'local_version' => 2, 'state' => 'running']);
        self::assertSame(0, DB::table('jobs')->count());
    }

    private function connect(CalendarTransportReceipt $receipt, bool $expireAccess = false): void
    {
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::sequence()->push([
                'access_token' => 'fixture-worker-access', 'refresh_token' => 'fixture-worker-refresh', 'expires_in' => 3600,
                'token_type' => 'Bearer', 'scope' => 'openid https://www.googleapis.com/auth/userinfo.email https://www.googleapis.com/auth/calendar.app.created',
            ])->push(['access_token' => 'refreshed-worker-access', 'refresh_token' => 'refresh-rotated', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'worker-fixture-subject', 'email' => 'worker@example.test', 'email_verified' => true,
            ]),
        ]);
        parse_str((string) parse_url($this->consent->start($this->org, $this->owner, 'worker-fixture-session'), PHP_URL_QUERY), $query);
        self::assertIsString($query['state']);
        self::assertTrue($this->consent->complete($this->org, $this->owner, 'worker-fixture-session', $query['state'], 'fake-code', PersonalGoogleCalendarOAuth::ISSUER));
        $grant = PersonalGoogleCalendarConnection::query()->sole();
        if ($expireAccess) {
            $grant->update(['access_expires_at' => now()->subMinute()]);
        }
        $this->generation = $grant->generation;
        $provision = app(PersonalCalendarProvisioning::class);
        $id = $provision->request($this->org, $this->owner, $this->generation)['id'];
        $claim = $provision->begin($this->org, $this->owner, $this->generation, $id);
        $provision->authorizeDispatch($this->org, $this->owner, $this->generation, $id, $claim);
        $provision->finish($this->org, $this->owner, $this->generation, $id, $claim, $receipt);
    }

    /** @return array{id:int,due_on:string} */
    private function occurrence(): array
    {
        $today = now('UTC')->toDateString();
        $todos = app(PersonalTodos::class);
        $series = $todos->create($this->org, $this->membership, 'Private fixture title', 'Private fixture note', new RecurrenceRule($today, 'once'), 'UTC');
        $todos->materialize($series, $this->org->id, $today);

        $row = DB::table('personal_todo_occurrences')->where('series_id', $series)->sole(['id', 'due_on']);

        return ['id' => (int) $row->id, 'due_on' => (string) $row->due_on];
    }

    private function stage(int $occurrence, int $version): int
    {
        return app(StagePersonalCalendarEvent::class)->stage($this->org, $this->owner, $occurrence, $version, $this->generation);
    }

    private function deliver(int $job): CalendarTransportState
    {
        return app(DeliverPersonalCalendarEvent::class)->deliver($this->org, $this->owner, $job);
    }

    private function events(): string
    {
        return 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode(self::CALENDAR).'/events';
    }

    private function rejects(int $status, callable $action): void
    {
        try {
            $action();
            $this->fail('Expected calendar worker refusal.');
        } catch (HttpException $exception) {
            self::assertSame($status, $exception->getStatusCode());
        }
    }
}
