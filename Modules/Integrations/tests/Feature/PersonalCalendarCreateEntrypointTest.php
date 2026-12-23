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
use Modules\Integrations\Models\PersonalCalendarProvision;
use Modules\Integrations\Models\PersonalGoogleCalendarConnection;
use Modules\Integrations\Services\Google\EnqueuePersonalCalendarProvision;
use Modules\Integrations\Services\Google\PersonalCalendarProvisioning;
use Modules\Integrations\Services\Google\PersonalGoogleCalendarConnections;
use Modules\Integrations\Services\Google\PersonalGoogleCalendarOAuth;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class PersonalCalendarCreateEntrypointTest extends TestCase
{
    private const PROVIDER = 'https://www.googleapis.com/calendar/v3/calendars';

    private User $owner;

    private User $ordinary;

    private Organization $org;

    private string $base;

    private int $generation;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame(0, Artisan::call('migrate:fresh'));
        config([
            'app.url' => 'https://workspace.example.test',
            'integrations-google-calendar.client_id' => 'fixture-create-client',
            'integrations-google-calendar.client_secret' => 'fixture-create-secret',
            'integrations-google-calendar.redirect_uri' => 'https://workspace.example.test/integrations/connections/google-calendar/callback',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'fixture-create-access', 'refresh_token' => 'fixture-create-refresh',
                'expires_in' => 3600, 'token_type' => 'Bearer', 'scope' => 'openid email https://www.googleapis.com/auth/calendar.app.created',
            ]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(['sub' => 'fixture-create-subject', 'email' => 'calendar@example.test', 'email_verified' => true]),
        ]);
        $this->owner = User::factory()->create();
        $this->ordinary = User::factory()->create();
        $dir = app(OrganizationProvisioning::class);
        $this->org = $dir->bootstrap($this->owner, 'Calendar create fixture', 'calendar-create-fixture');
        $membership = Membership::query()->where('organization_id', $this->org->id)->where('user_id', $this->owner->id)->sole();
        $dir->addMember($this->org, $this->ordinary, 'Ordinary', 'member', $membership);
        $this->base = '/work/'.$this->org->slug.'/integrations/connections/google-calendar';
        $consent = app(PersonalGoogleCalendarConnections::class);
        parse_str((string) parse_url($consent->start($this->org, $this->ordinary, 'fixture-session'), PHP_URL_QUERY), $state);
        self::assertIsString($state['state']);
        self::assertTrue($consent->complete($this->org, $this->ordinary, 'fixture-session', $state['state'], 'fixture-code', PersonalGoogleCalendarOAuth::ISSUER));
        $this->generation = PersonalGoogleCalendarConnection::query()->sole()->generation;
    }

    protected function tearDown(): void
    {
        RefreshDatabaseState::$migrated = false;
        parent::tearDown();
    }

    public function test_explicit_owner_generation_queues_atomically_then_creates_once_outside_transaction(): void
    {
        $path = $this->base.'/provision';
        $payload = ['generation' => $this->generation, 'confirmed' => true];
        $this->actingAs($this->ordinary)->postJson($path, $payload)->assertNotFound();
        config(['integrations-google-calendar.enabled' => true]);
        $this->actingAs($this->owner)->postJson($path, $payload)->assertStatus(409)->assertJsonPath('state', 'disconnected');
        $this->actingAs($this->ordinary)->postJson($path, [...$payload, 'confirmed' => false])->assertUnprocessable();
        $this->postJson($path, [...$payload, 'generation' => $this->generation + 1])->assertStatus(409);
        $this->assertDatabaseCount('personal_calendar_provisions', 0);
        $this->assertDatabaseCount('jobs', 0);

        DB::beginTransaction();
        try {
            app(EnqueuePersonalCalendarProvision::class)->enqueue($this->org, $this->ordinary, $this->generation);
            $this->assertDatabaseCount('personal_calendar_provisions', 1);
            $this->assertDatabaseCount('jobs', 1);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('personal_calendar_provisions', 0);
        $this->assertDatabaseCount('jobs', 0);
        Http::assertSentCount(2);

        $this->postJson($path, $payload)->assertStatus(202)->assertJsonPath('calendar', 'setup_pending')->assertHeader('Cache-Control', 'no-store, private');
        $this->postJson($path, $payload)->assertStatus(202);
        $this->assertDatabaseCount('personal_calendar_provisions', 1);
        $this->assertDatabaseCount('jobs', 2);
        foreach (DB::table('jobs')->pluck('payload') as $job) {
            self::assertStringNotContainsString('fixture-create-access', $job);
            self::assertStringNotContainsString('fixture-create-refresh', $job);
            self::assertStringNotContainsString('fixture-create-subject', $job);
        }
        Http::assertSentCount(2);
        Http::fake([self::PROVIDER.'?*' => static function (Request $request) {
            self::assertSame(0, DB::transactionLevel());
            self::assertSame('sending', PersonalCalendarProvision::query()->sole()->state);
            self::assertNotNull(PersonalCalendarProvision::query()->sole()->dispatched_at);
            self::assertSame(['summary' => 'Elcomware Workspace Tasks', 'timeZone' => 'UTC'], $request->data());
            self::assertTrue($request->hasHeader('Authorization', 'Bearer fixture-create-access'));

            return Http::response(['id' => 'fixture@group.calendar.google.com']);
        }]);
        $this->work();
        $this->work();
        Http::assertSentCount(1);
        $this->getJson($this->base)->assertJsonPath('calendar', 'ready')->assertDontSee('fixture@group.calendar.google.com')->assertDontSee('fixture-create-access');
        $this->travel(61)->seconds(); // Do not bypass the production per-actor throttle.
        $this->postJson($path, $payload)->assertStatus(202)->assertJsonPath('calendar', 'ready');
        $this->travelBack();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('personal_calendar_outbox', 0);
        Http::assertSentCount(1);
    }

    public function test_expired_token_before_request_and_before_worker_never_spends_create_claim(): void
    {
        config(['integrations-google-calendar.enabled' => true]);
        $grant = PersonalGoogleCalendarConnection::query()->sole();
        $grant->update(['access_expires_at' => now()->subSecond()]);
        $this->actingAs($this->ordinary)->postJson($this->base.'/provision', ['confirmed' => true, 'generation' => $this->generation])
            ->assertStatus(409)->assertJsonPath('state', 'reauthorization_required');
        $this->assertDatabaseCount('personal_calendar_provisions', 0);
        $this->assertDatabaseCount('jobs', 0);
        $grant->update(['access_expires_at' => now()->addHour()]);
        $this->postJson($this->base.'/provision', ['confirmed' => true, 'generation' => $this->generation])->assertStatus(202);
        $grant->update(['access_expires_at' => now()->subSecond()]);
        Http::fake([]);
        $this->work();
        Http::assertNothingSent();
        $this->assertDatabaseHas('personal_calendar_provisions', ['state' => 'ready', 'attempt_digest' => null, 'dispatched_at' => null]);
        $this->getJson($this->base)->assertJsonPath('state', 'reauthorization_required');
    }

    public function test_disabled_worker_leaves_ready_explicit_requeue_and_ambiguous_post_never_replays(): void
    {
        config(['integrations-google-calendar.enabled' => true]);
        $payload = ['confirmed' => true, 'generation' => $this->generation];
        $this->actingAs($this->ordinary)->postJson($this->base.'/provision', $payload)->assertStatus(202);
        config(['integrations-google-calendar.enabled' => false]);
        Http::fake([]);
        $this->work();
        Http::assertNothingSent();
        $this->assertDatabaseHas('personal_calendar_provisions', ['state' => 'ready', 'attempt_digest' => null]);
        config(['integrations-google-calendar.enabled' => true]);
        $this->postJson($this->base.'/provision', $payload)->assertStatus(202);
        Http::fake([self::PROVIDER.'?*' => Http::response(['error' => 'synthetic ambiguous provider body'], 503)]);
        $this->work();
        Http::assertSentCount(1);
        $this->assertDatabaseHas('personal_calendar_provisions', ['state' => 'needs_review', 'provider_calendar_id' => null]);
        $this->postJson($this->base.'/provision', $payload)->assertStatus(409)->assertJsonPath('calendar', 'review_needed')->assertDontSee('synthetic ambiguous provider body');
        $this->assertDatabaseCount('jobs', 0);
        Http::assertSentCount(1);
        PersonalGoogleCalendarConnection::query()->sole()->update(['access_expires_at' => now()->subSecond()]);
        $this->getJson($this->base)->assertJsonPath('state', 'reauthorization_required')->assertJsonPath('calendar', 'review_needed');
        config(['integrations-google-calendar.enabled' => false]);
        $this->getJson($this->base)->assertJsonPath('state', 'disabled')->assertJsonPath('calendar', 'review_needed');
    }

    public function test_revocation_during_create_cannot_persist_late_receipt(): void
    {
        config(['integrations-google-calendar.enabled' => true]);
        $this->actingAs($this->ordinary)->postJson($this->base.'/provision', ['confirmed' => true, 'generation' => $this->generation])->assertStatus(202);
        Http::fake([self::PROVIDER.'?*' => function () {
            app(PersonalGoogleCalendarConnections::class)->disconnect($this->org, $this->ordinary);

            return Http::response(['id' => 'late@group.calendar.google.com']);
        }]);
        $this->work();
        Http::assertSentCount(1);
        $this->assertDatabaseHas('personal_calendar_provisions', ['state' => 'invalidated', 'provider_calendar_id' => null]);
        $this->getJson($this->base)->assertJsonPath('state', 'disconnected')->assertJsonPath('calendar', 'review_needed');
    }

    public function test_committed_dispatch_credential_cannot_be_replaced_before_call(): void
    {
        $service = app(PersonalCalendarProvisioning::class);
        $id = $service->request($this->org, $this->ordinary, $this->generation, true)['id'];
        $cap = $service->begin($this->org, $this->ordinary, $this->generation, $id, true);
        $auth = $service->authorizeCreateDispatch($this->org, $this->ordinary, $this->generation, $id, $cap);
        PersonalGoogleCalendarConnection::query()->sole()->update(['access_token' => 'replacement-access']);
        Http::fake([]);
        try {
            $service->assertCurrentCreateDispatch($this->org, $this->ordinary, $this->generation, $id, $cap, $auth);
            $this->fail('Expected credential-rotation refusal.');
        } catch (HttpException $failure) {
            self::assertSame(409, $failure->getStatusCode());
        }
        Http::assertNothingSent();
    }

    private function work(): void
    {
        self::assertSame(0, Artisan::call('queue:work', ['connection' => 'personal_calendar_database', '--queue' => 'personal-calendar', '--once' => true]));
    }
}
