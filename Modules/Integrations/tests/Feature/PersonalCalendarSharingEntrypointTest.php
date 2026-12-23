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
use Illuminate\Support\Facades\Queue;
use Modules\Delivery\Services\PersonalWork\PersonalTodos;
use Modules\Delivery\Services\PersonalWork\RecurrenceRule;
use Modules\Integrations\Jobs\CreatePersonalCalendar;
use Modules\Integrations\Models\PersonalGoogleCalendarConnection;
use Modules\Integrations\Services\Google\CalendarTransportReceipt;
use Modules\Integrations\Services\Google\CalendarTransportState;
use Modules\Integrations\Services\Google\PersonalCalendarProvisioning;
use Modules\Integrations\Services\Google\PersonalCalendarSharingStatus;
use Modules\Integrations\Services\Google\PersonalGoogleCalendarConnections;
use Modules\Integrations\Services\Google\PersonalGoogleCalendarOAuth;
use Modules\Integrations\Services\Google\StagePersonalCalendarEvent;
use Tests\TestCase;

final class PersonalCalendarSharingEntrypointTest extends TestCase
{
    private const CALENDAR = 'fixture-sharing@group.calendar.google.com';

    private User $owner;

    private User $stranger;

    private Organization $org;

    private Membership $membership;

    private Membership $strangerMembership;

    private string $base;

    private int $generation;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame(0, Artisan::call('migrate:fresh'));
        config([
            'app.url' => 'https://workspace.example.test',
            'integrations-google-calendar.client_id' => 'fixture-sharing-client',
            'integrations-google-calendar.client_secret' => 'fixture-sharing-secret',
            'integrations-google-calendar.redirect_uri' => 'https://workspace.example.test/integrations/connections/google-calendar/callback',
            'integrations-google-calendar.event_namespace' => 'fixture-sharing-namespace',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fixture-sharing-access', 'refresh_token' => 'fixture-sharing-refresh', 'expires_in' => 3600,
                'token_type' => 'Bearer', 'scope' => 'openid email https://www.googleapis.com/auth/calendar.app.created',
            ]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(['sub' => 'fixture-sharing-subject', 'email' => 'private@example.test', 'email_verified' => true]),
        ]);
        $manager = User::factory()->create();
        $this->owner = User::factory()->create();
        $this->stranger = User::factory()->create();
        $dir = app(OrganizationProvisioning::class);
        $this->org = $dir->bootstrap($manager, 'Calendar sharing fixture', 'calendar-sharing-fixture');
        $managerMembership = Membership::query()->where('organization_id', $this->org->id)->where('user_id', $manager->id)->sole();
        $dir->addMember($this->org, $this->owner, 'Ordinary owner', 'member', $managerMembership);
        $dir->addMember($this->org, $this->stranger, 'Ordinary stranger', 'member', $managerMembership);
        $this->membership = Membership::query()->where('organization_id', $this->org->id)->where('user_id', $this->owner->id)->sole();
        $this->strangerMembership = Membership::query()->where('organization_id', $this->org->id)->where('user_id', $this->stranger->id)->sole();
        $this->base = '/work/'.$this->org->slug.'/integrations/connections/google-calendar/occurrences';
        $consent = app(PersonalGoogleCalendarConnections::class);
        parse_str((string) parse_url($consent->start($this->org, $this->owner, 'sharing-fixture-session'), PHP_URL_QUERY), $state);
        self::assertIsString($state['state']);
        self::assertTrue($consent->complete($this->org, $this->owner, 'sharing-fixture-session', $state['state'], 'fixture-code', PersonalGoogleCalendarOAuth::ISSUER));
        $this->generation = PersonalGoogleCalendarConnection::query()->sole()->generation;
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_owner_explicitly_shares_one_recurring_occurrence_after_confirmed_destination_only(): void
    {
        $ids = $this->daily($this->membership, 3);
        $foreign = $this->daily($this->strangerMembership, 2);
        $id = $ids[0];
        $path = $this->base.'/'.$id.'/share';
        $payload = ['confirmed' => true, 'version' => 1, 'generation' => $this->generation];
        $this->actingAs($this->owner)->postJson($path, $payload)->assertNotFound();
        $this->postJson($this->base.'/status', ['occurrences' => [$id, $foreign[0], 99999999]])->assertOk()
            ->assertExactJson(['generation' => null, 'items' => [['occurrence' => $id, 'version' => 1, 'state' => 'unavailable', 'canShare' => false, 'sentVersion' => null]]]);
        config(['integrations-google-calendar.enabled' => true]);
        $this->postJson($path, $payload)->assertStatus(409)->assertJsonPath('items.0.state', 'unavailable');
        $this->assertDatabaseCount('personal_calendar_event_maps', 0);
        $this->assertDatabaseCount('personal_calendar_outbox', 0);
        $this->assertDatabaseCount('jobs', 0);
        $this->confirmDestination();
        $this->postJson($path, [...$payload, 'version' => 2])->assertStatus(409);
        $this->postJson($path, [...$payload, 'generation' => $this->generation + 1])->assertStatus(409);
        $this->postJson($path, [...$payload, 'confirmed' => false])->assertUnprocessable();
        $this->postJson($path, [...$payload, 'title' => 'Leak attempt'])->assertUnprocessable();
        $this->actingAs($this->stranger)->postJson($path, $payload)->assertNotFound();
        $this->postJson($this->base.'/status', ['occurrences' => [$id]])->assertExactJson(['generation' => null, 'items' => []]);
        $this->actingAs($this->owner);
        $this->postJson($this->base.'/status', ['occurrences' => [$id, $id]])->assertUnprocessable();
        $this->postJson($this->base.'/status', ['occurrences' => range(1, 26)])->assertUnprocessable();
        Http::assertSentCount(2);

        $this->postJson($path, $payload)->assertStatus(202)->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('items.0.state', 'pending')->assertJsonPath('items.0.canShare', true);
        $this->postJson($path, $payload)->assertStatus(202);
        $this->assertDatabaseCount('personal_calendar_event_maps', 1);
        $this->assertDatabaseCount('personal_calendar_outbox', 1);
        $this->assertDatabaseCount('jobs', 2);
        self::assertSame(1, DB::table('audit_events')->where('action', 'integration.personal_calendar_occurrence_queued')->count());
        $this->postJson($this->base.'/status', ['occurrences' => $ids])->assertJsonPath('items.0.state', 'pending')
            ->assertJsonPath('items.1.state', 'not_shared')->assertJsonPath('items.2.state', 'not_shared')
            ->assertDontSee('fixture-sharing-access')->assertDontSee(self::CALENDAR)->assertDontSee('Private daily title');
        Http::assertSentCount(2);

        Http::fake([$this->events().'?*' => static function (Request $request) {
            self::assertSame(0, DB::transactionLevel());
            self::assertSame('Workspace task', $request['summary']);
            self::assertArrayNotHasKey('description', $request->data());
            self::assertArrayNotHasKey('attendees', $request->data());
            self::assertStringNotContainsString('Private daily title', json_encode($request->data(), JSON_THROW_ON_ERROR));

            return Http::response($request->data() + ['etag' => '"fixture-event"']);
        }]);
        $this->work();
        $this->work();
        Http::assertSentCount(1);
        $this->postJson($this->base.'/status', ['occurrences' => $ids])->assertJsonPath('items.0.state', 'sent')
            ->assertJsonPath('items.0.sentVersion', 1)->assertJsonPath('items.0.canShare', false)
            ->assertJsonPath('items.1.state', 'not_shared');
        app(PersonalTodos::class)->editOccurrence($this->org, $this->membership, $id, 1, 'Edited private title', now('UTC')->addDay()->toDateString());
        $this->postJson($this->base.'/status', ['occurrences' => $ids])->assertJsonPath('items.0.state', 'changed')
            ->assertJsonPath('items.0.version', 2)->assertJsonPath('items.0.sentVersion', 1)->assertJsonPath('items.0.canShare', true);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('personal_calendar_outbox', 1);
        Http::assertSentCount(1);
    }

    public function test_ambiguous_earlier_selected_revision_cannot_be_bypassed_by_local_edit(): void
    {
        config(['integrations-google-calendar.enabled' => true]);
        $this->confirmDestination();
        $ids = $this->daily($this->membership, 2);
        $id = $ids[0];
        $path = $this->base.'/'.$id.'/share';
        $this->actingAs($this->owner)->postJson($path, ['confirmed' => true, 'version' => 1, 'generation' => $this->generation])->assertStatus(202);
        Http::fake([$this->events().'?*' => Http::response(['error' => 'synthetic ambiguous'], 503)]);
        $this->work();
        Http::assertSentCount(1);
        app(PersonalTodos::class)->editOccurrence($this->org, $this->membership, $id, 1, 'Edited title', now('UTC')->addDay()->toDateString());
        $this->postJson($path, ['confirmed' => true, 'version' => 2, 'generation' => $this->generation])->assertStatus(409)
            ->assertJsonPath('items.0.state', 'review_needed')->assertJsonPath('items.0.canShare', false);
        $this->assertDatabaseCount('personal_calendar_outbox', 1);
        $this->assertDatabaseCount('jobs', 0);
        Http::assertSentCount(1);
    }

    public function test_status_has_bounded_queries_and_confirmed_destination_remains_eligible_for_refresh(): void
    {
        config(['integrations-google-calendar.enabled' => true]);
        $this->confirmDestination();
        $ids = $this->daily($this->membership, 25);
        $stage = app(StagePersonalCalendarEvent::class);
        foreach ($ids as $id) {
            $stage->stage($this->org, $this->owner, $id, 1, $this->generation, true);
        }
        PersonalGoogleCalendarConnection::query()->sole()->update(['access_expires_at' => now()->subSecond()]);
        $status = app(PersonalCalendarSharingStatus::class);
        $counts = [];
        foreach ([[$ids[0]], $ids] as $batch) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $result = $status->read($this->org, $this->owner, $batch);
            $counts[] = count(DB::getQueryLog());
            DB::disableQueryLog();
            self::assertCount(count($batch), $result['items']);
            self::assertSame($this->generation, $result['generation']);
            self::assertTrue($result['items'][0]['canShare']);
        }
        self::assertLessThan(15, max($counts));
        self::assertLessThanOrEqual(1, abs($counts[1] - $counts[0]));
        Http::assertSentCount(2);
    }

    public function test_confirmed_destination_stays_connected_for_worker_refresh_and_malformed_state_never_enables_setup(): void
    {
        config(['integrations-google-calendar.enabled' => true]);
        $this->confirmDestination();
        $this->actingAs($this->owner);
        $path = substr($this->base, 0, -strlen('/occurrences'));
        PersonalGoogleCalendarConnection::query()->sole()->update(['access_expires_at' => now()->subSecond()]);
        $this->getJson($path)->assertOk()->assertJsonPath('state', 'connected')->assertJsonPath('calendar', 'ready');
        DB::table('personal_calendar_provisions')->update(['provider_calendar_id' => 'malformed']);
        $this->getJson($path)->assertOk()->assertJsonPath('calendar', 'review_needed');
        DB::table('personal_calendar_provisions')->update(['state' => 'ready', 'provider_calendar_id' => null]);
        PersonalGoogleCalendarConnection::query()->sole()->update(['access_expires_at' => now()->addHour()]);
        $this->getJson($path)->assertOk()->assertJsonPath('calendar', 'review_needed');
        $before = DB::table('personal_calendar_provisions')->sole();
        $this->postJson($path.'/provision', ['confirmed' => true, 'generation' => $this->generation])->assertStatus(409);
        $this->assertDatabaseCount('jobs', 0);
        Queue::connection('personal_calendar_database')->pushOn('personal-calendar', new CreatePersonalCalendar((int) $before->id));
        $this->work();
        self::assertEquals($before, DB::table('personal_calendar_provisions')->sole());
        Http::assertSentCount(2);
    }

    public function test_committed_creation_claim_is_creating_not_resumable(): void
    {
        config(['integrations-google-calendar.enabled' => true]);
        $service = app(PersonalCalendarProvisioning::class);
        $id = $service->request($this->org, $this->owner, $this->generation)['id'];
        $service->begin($this->org, $this->owner, $this->generation, $id);
        $path = substr($this->base, 0, -strlen('/occurrences'));
        $this->actingAs($this->owner)->getJson($path)->assertOk()->assertJsonPath('calendar', 'creating');
        $this->travel(61)->seconds();
        $this->getJson($path)->assertOk()->assertJsonPath('calendar', 'review_needed');
        Http::assertSentCount(2);
    }

    public function test_invalid_confirmed_destination_and_unexpected_worker_error_fail_closed(): void
    {
        config(['integrations-google-calendar.enabled' => true]);
        $this->confirmDestination();
        $id = $this->daily($this->membership, 1)[0];
        $path = $this->base.'/'.$id.'/share';
        $payload = ['confirmed' => true, 'version' => 1, 'generation' => $this->generation];
        $this->actingAs($this->owner);
        DB::table('personal_calendar_provisions')->update(['provider_calendar_id' => 'invalid destination']);
        $this->postJson($this->base.'/status', ['occurrences' => [$id]])->assertJsonPath('items.0.state', 'unavailable');
        $this->postJson($path, $payload)->assertStatus(409);
        $this->assertDatabaseCount('personal_calendar_outbox', 0);
        DB::table('personal_calendar_provisions')->update(['provider_calendar_id' => self::CALENDAR]);
        $this->postJson($path, $payload)->assertStatus(202);
        Http::fake([$this->events().'?*' => static function (): never {
            throw new \RuntimeException('synthetic-sensitive-provider-error');
        }]);
        $this->work();
        $this->assertDatabaseCount('failed_jobs', 1);
        $failure = DB::table('failed_jobs')->sole();
        self::assertStringNotContainsString('synthetic-sensitive-provider-error', (string) $failure->exception);
        self::assertStringContainsString('Personal calendar delivery interrupted.', (string) $failure->exception);
        $this->travel(91)->seconds();
        $this->postJson($this->base.'/status', ['occurrences' => [$id]])->assertJsonPath('items.0.state', 'review_needed');
        $this->postJson($path, $payload)->assertStatus(409);
        $this->assertDatabaseCount('jobs', 0);
    }

    /** @return list<int> */
    private function daily(Membership $member, int $count): array
    {
        $series = app(PersonalTodos::class)->create($this->org, $member, 'Private daily title', 'Private note', new RecurrenceRule(now('UTC')->toDateString(), 'daily', count: $count), 'UTC');

        return array_values(DB::table('personal_todo_occurrences')->where('organization_id', $this->org->id)->where('series_id', $series)->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all());
    }

    private function confirmDestination(): void
    {
        $service = app(PersonalCalendarProvisioning::class);
        $id = $service->request($this->org, $this->owner, $this->generation)['id'];
        $capability = $service->begin($this->org, $this->owner, $this->generation, $id);
        $service->authorizeDispatch($this->org, $this->owner, $this->generation, $id, $capability);
        self::assertSame('confirmed', $service->finish($this->org, $this->owner, $this->generation, $id, $capability,
            new CalendarTransportReceipt(CalendarTransportState::Confirmed, calendarId: self::CALENDAR)));
    }

    private function events(): string
    {
        return 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode(self::CALENDAR).'/events';
    }

    private function work(): void
    {
        self::assertSame(0, Artisan::call('queue:work', ['connection' => 'personal_calendar_database', '--queue' => 'personal-calendar', '--once' => true]));
    }
}
