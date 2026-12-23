<?php

namespace Modules\Integrations\Tests\Feature;

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Delivery\Services\PersonalWork\PersonalTodos;
use Modules\Delivery\Services\PersonalWork\RecurrenceRule;
use Modules\Integrations\Services\Google\PersonalGoogleCalendarConnections;
use Modules\Integrations\Services\Google\StagePersonalCalendarEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class PersonalCalendarOutboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_explicit_owner_staging_pins_generation_and_version_without_provider_delivery(): void
    {
        config([
            'app.url' => 'https://workspace.example.test',
            'integrations-google-calendar.client_id' => 'synthetic-calendar-client',
            'integrations-google-calendar.client_secret' => 'synthetic-secret',
            'integrations-google-calendar.redirect_uri' => 'https://workspace.example.test/integrations/connections/google-calendar/callback',
            'integrations-google-calendar.event_namespace' => 'synthetic-installation-1',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'fixture-access', 'refresh_token' => 'fixture-refresh', 'expires_in' => 3600, 'token_type' => 'Bearer', 'scope' => 'openid email https://www.googleapis.com/auth/calendar.app.created']),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(['sub' => 'stable-calendar-subject', 'email' => 'calendar@example.test', 'email_verified' => true]),
        ]);
        $provision = app(OrganizationProvisioning::class);
        $user = User::factory()->create();
        $org = $provision->bootstrap($user, 'Calendar owner', 'calendar-outbox');
        $foreign = $provision->bootstrap($user, 'Other tenant', 'foreign-cal-outbox');
        $owner = Membership::query()->where('organization_id', $org->id)->sole();
        $otherUser = User::factory()->create();
        $other = Membership::create(['organization_id' => $org->id, 'user_id' => $otherUser->id, 'status' => 'active']);
        $consent = app(PersonalGoogleCalendarConnections::class);
        $todos = app(PersonalTodos::class);
        $stage = app(StagePersonalCalendarEvent::class);
        $today = now()->toDateString();
        $series = $todos->create($org, $owner, 'Private calendar title', 'Private note', new RecurrenceRule($today, 'once'), 'UTC');
        $occurrence = DB::table('personal_todo_occurrences')->where('series_id', $series)->sole();
        $this->assertDatabaseCount('personal_calendar_outbox', 0);
        $this->rejectWith(409, fn () => $stage->stage($org, $user, $occurrence->id, $occurrence->version, 1));
        parse_str((string) parse_url($consent->start($org, $user, 'session'), PHP_URL_QUERY), $query);
        $this->assertIsString($query['state']);
        $this->assertTrue($consent->complete($org, $user, 'session', $query['state'], 'code', null));
        $connection = DB::table('personal_google_calendar_connections')->where('organization_id', $org->id)->sole();
        $generation = $connection->generation;
        $this->assertSame($generation, $connection->grant_generation);
        $this->assertDatabaseCount('personal_calendar_outbox', 0);
        $this->rejectWith(404, fn () => $stage->stage($org, $otherUser, $occurrence->id, $occurrence->version, $generation));
        $this->rejectWith(404, fn () => $stage->stage($foreign, $user, $occurrence->id, $occurrence->version, $generation));
        $this->rejectWith(409, fn () => $stage->stage($org, $user, $occurrence->id, $occurrence->version + 1, $generation));
        $job = $stage->stage($org, $user, $occurrence->id, $occurrence->version, $generation);
        $this->assertSame($job, $stage->stage($org, $user, $occurrence->id, $occurrence->version, $generation));
        $this->assertDatabaseCount('personal_calendar_outbox', 1);
        $map = DB::table('personal_calendar_event_maps')->sole();
        $this->assertMatchesRegularExpression('/^ec[0-9a-f]{64}$/D', $map->event_id);
        $this->assertStringNotContainsString('Private', json_encode([$map, DB::table('personal_calendar_outbox')->sole()], JSON_THROW_ON_ERROR));
        config(['integrations-google-calendar.event_namespace' => 'different-installation-2']);
        $this->rejectWith(409, fn () => $stage->stage($org, $user, $occurrence->id, $occurrence->version, $generation));
        config(['integrations-google-calendar.event_namespace' => 'synthetic-installation-1']);
        $user->forceFill(['email_verified_at' => null])->save();
        $this->rejectWith(404, fn () => $stage->stage($org, $user, $occurrence->id, $occurrence->version, $generation));
        $user->forceFill(['email_verified_at' => now()])->save();
        Membership::query()->whereKey($owner->id)->update(['status' => 'suspended']);
        $this->rejectWith(404, fn () => $stage->stage($org, $user, $occurrence->id, $occurrence->version, $generation));
        Membership::query()->whereKey($owner->id)->update(['status' => 'active']);

        $todos->editOccurrence($org, $owner, $occurrence->id, $occurrence->version, 'Changed local title', $today);
        $version = (int) DB::table('personal_todo_occurrences')->where('id', $occurrence->id)->value('version');
        $this->rejectWith(409, fn () => $stage->stage($org, $user, $occurrence->id, $occurrence->version, $generation));
        $currentJob = $stage->stage($org, $user, $occurrence->id, $version, $generation);
        $this->assertDatabaseHas('personal_calendar_outbox', ['id' => $job, 'state' => 'superseded']);
        $this->assertDatabaseHas('personal_calendar_outbox', ['id' => $currentJob, 'state' => 'pending']);
        $this->assertSame($map->event_id, DB::table('personal_calendar_event_maps')->sole()->event_id);
        // An abandoned reconnect invalidates the old grant and cancels pending jobs.
        parse_str((string) parse_url($consent->start($org, $user, 'session'), PHP_URL_QUERY), $query);
        $this->assertIsString($query['state']);
        $this->assertFalse($consent->complete($org, $user, 'session', $query['state'], null, null));
        $this->assertSame('reauthorization_required', $consent->status($org, $user)['state']);
        $nextGeneration = (int) DB::table('personal_google_calendar_connections')->where('organization_id', $org->id)->value('generation');
        $this->assertDatabaseHas('personal_calendar_outbox', ['id' => $currentJob, 'state' => 'cancelled']);
        $this->rejectWith(409, fn () => $stage->stage($org, $user, $occurrence->id, $version, $nextGeneration));
        parse_str((string) parse_url($consent->start($org, $user, 'session'), PHP_URL_QUERY), $query);
        $this->assertIsString($query['state']);
        $this->assertTrue($consent->complete($org, $user, 'session', $query['state'], 'code', null));
        $nextGeneration = (int) DB::table('personal_google_calendar_connections')->where('organization_id', $org->id)->value('generation');
        $this->rejectWith(409, fn () => $stage->stage($org, $user, $occurrence->id, $version, $nextGeneration));
        $newSeries = $todos->create($org, $owner, 'New local task', null, new RecurrenceRule($today, 'once'), 'UTC');
        $new = DB::table('personal_todo_occurrences')->where('series_id', $newSeries)->sole();
        try {
            DB::transaction(function () use ($stage, $org, $user, $new, $nextGeneration): void {
                $stage->stage($org, $user, $new->id, $new->version, $nextGeneration);
                throw new \RuntimeException('Synthetic rollback.');
            });
        } catch (\RuntimeException $error) {
            $this->assertSame('Synthetic rollback.', $error->getMessage());
        }
        $this->assertDatabaseCount('personal_calendar_event_maps', 1);
        $this->assertDatabaseCount('personal_calendar_outbox', 2);
        $skippedSeries = $todos->create($org, $owner, 'Skip this task', null, new RecurrenceRule($today, 'once'), 'UTC');
        $skipped = DB::table('personal_todo_occurrences')->where('series_id', $skippedSeries)->sole();
        $todos->setStatus($org, $owner, $skipped->id, $skipped->version, 'skipped');
        $this->rejectWith(404, fn () => $stage->stage($org, $user, $skipped->id, $skipped->version + 1, $nextGeneration));
        $pending = $stage->stage($org, $user, $new->id, $new->version, $nextGeneration);
        $consent->disconnect($org, $user);
        $this->assertDatabaseHas('personal_calendar_outbox', ['id' => $pending, 'state' => 'cancelled']);
        $this->assertDatabaseCount('personal_calendar_event_maps', 2);
        Http::assertSentCount(4);
    }

    private function rejectWith(int $status, callable $operation): void
    {
        try {
            $operation();
            $this->fail('Expected request rejection.');
        } catch (HttpException $error) {
            $this->assertSame($status, $error->getStatusCode());
        }
    }
}
