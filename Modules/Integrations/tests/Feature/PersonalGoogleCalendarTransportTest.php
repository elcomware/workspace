<?php

namespace Modules\Integrations\Tests\Feature;

use DateTimeImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Modules\Integrations\Services\Google\CalendarEventDraft;
use Modules\Integrations\Services\Google\CalendarTransportState;
use Modules\Integrations\Services\Google\PersonalGoogleCalendarOAuth;
use Modules\Integrations\Services\Google\PersonalGoogleCalendarTransport;
use Tests\TestCase;

final class PersonalGoogleCalendarTransportTest extends TestCase
{
    private const string ROOT = 'https://www.googleapis.com/calendar/v3/calendars';

    private const string CALENDAR = 'fakefixture@group.calendar.google.com';

    private PersonalGoogleCalendarOAuth $oauth;

    private PersonalGoogleCalendarTransport $transport;

    private string $binding;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.url' => 'https://workspace.example.test',
            'integrations-google-calendar.client_id' => 'fixture-calendar-client',
            'integrations-google-calendar.client_secret' => 'fixture-calendar-secret',
            'integrations-google-calendar.redirect_uri' => 'https://workspace.example.test/integrations/connections/google-calendar/callback',
        ]);
        $this->oauth = app(PersonalGoogleCalendarOAuth::class);
        $this->transport = app(PersonalGoogleCalendarTransport::class);
        $binding = $this->oauth->clientBinding();
        self::assertNotNull($binding);
        $this->binding = $binding;
        Http::preventStrayRequests();
    }

    public function test_refresh_uses_exact_client_without_requesting_broader_scope(): void
    {
        $reply = ['access_token' => 'fake-access', 'expires_in' => 3600, 'token_type' => 'Bearer'];
        Http::fake(['https://oauth2.googleapis.com/token' => Http::sequence()
            ->push($reply)
            ->push($reply + ['scope' => 'https://www.googleapis.com/auth/calendar'])
            ->push($reply + ['scope' => PersonalGoogleCalendarOAuth::CALENDAR_SCOPE, 'refresh_token' => 'fake-rotated'])]);

        self::assertNull($this->oauth->refresh('fake-refresh', str_repeat('0', 64)));
        Http::assertNothingSent();
        self::assertSame('fake-access', $this->oauth->refresh('fake-refresh', $this->binding)?->accessToken);
        self::assertNull($this->oauth->refresh('fake-refresh', $this->binding));
        self::assertSame('fake-rotated', $this->oauth->refresh('fake-refresh', $this->binding)?->refreshToken);
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://oauth2.googleapis.com/token'
            && $request->method() === 'POST' && $request->data() === [
                'grant_type' => 'refresh_token', 'client_id' => 'fixture-calendar-client',
                'client_secret' => 'fixture-calendar-secret', 'refresh_token' => 'fake-refresh',
            ]);
    }

    public function test_refresh_discards_reply_if_client_config_rotates_in_flight(): void
    {
        Http::fake(['https://oauth2.googleapis.com/token' => function () {
            config(['integrations-google-calendar.client_id' => 'new-fixture-calendar-client']);

            return Http::response(['access_token' => 'fake-access', 'expires_in' => 3600, 'token_type' => 'Bearer']);
        }]);

        self::assertNull($this->oauth->refresh('fake-refresh', $this->binding));
        Http::assertSentCount(1);
    }

    public function test_calendar_create_returns_confirmed_id_or_quarantines_each_ambiguous_receipt_without_retry(): void
    {
        Http::fake([self::ROOT.'?*' => Http::sequence()
            ->push(['id' => self::CALENDAR])
            ->push(['id' => 'primary'])
            ->push([], 429)
            ->push([], 503)
            ->push([], 302, ['Location' => 'https://example.test/not-allowed'])]);
        self::assertSame(self::CALENDAR, $this->transport->createSecondary('token', $this->binding)->calendarId);
        foreach ([2, 3, 4, 5] as $count) {
            self::assertSame(CalendarTransportState::NeedsReview, $this->transport->createSecondary('token', $this->binding)->state);
            Http::assertSentCount($count);
        }
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->data() === ['summary' => 'Elcomware Workspace Tasks', 'timeZone' => 'UTC']);
    }

    public function test_calendar_create_quarantines_transport_failure_without_a_second_post(): void
    {
        $attempts = 0;
        Http::fake([self::ROOT.'?*' => function (Request $request) use (&$attempts) {
            $attempts++;

            return Http::failedConnection()($request);
        }]);

        self::assertSame(CalendarTransportState::NeedsReview, $this->transport->createSecondary('token', $this->binding)->state);
        self::assertSame(1, $attempts);
    }

    public function test_calendar_payload_dates_are_pinned_and_private(): void
    {
        $draft = $this->draft();
        self::assertSame(['date' => '2028-02-29'], $draft->fields()['start']);
        self::assertSame(['date' => '2028-03-01'], $draft->fields()['end']);
        $timed = CalendarEventDraft::timed($draft->id, 'Timed', str_repeat('b', 64),
            new DateTimeImmutable('2027-03-14T01:45:00-05:00'), new DateTimeImmutable('2027-03-14T03:15:00-04:00'));
        self::assertSame(['dateTime' => '2027-03-14T06:45:00Z'], $timed->fields()['start']);
        self::assertSame(['dateTime' => '2027-03-14T07:15:00Z'], $timed->fields()['end']);
        $remote = $timed->insertFields();
        $remote['start'] = ['dateTime' => '2027-03-14T01:45:00-05:00'];
        self::assertTrue($timed->sameProjection($remote));
        self::assertSame(['id', 'extendedProperties', 'summary', 'start', 'end'], array_keys($timed->insertFields()));
        $this->expectException(InvalidArgumentException::class);
        CalendarEventDraft::allDay($draft->id, 'Invalid date', str_repeat('b', 64), '2027-02-29');
    }

    public function test_collision_reads_exact_id_only_and_confirms_matching_private_projection(): void
    {
        $draft = $this->draft();
        Http::fake([
            $this->events().'?*' => Http::response([], 409),
            $this->events().'/'.$draft->id.'?*' => Http::response($draft->insertFields() + ['etag' => '"remote-v1"']),
        ]);
        $receipt = $this->transport->insert('token', $this->binding, self::CALENDAR, $draft);
        self::assertSame(CalendarTransportState::Confirmed, $receipt->state);
        self::assertSame('"remote-v1"', $receipt->etag);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && str_contains($request->url(), 'sendUpdates=none') && $request->data() === $draft->insertFields());
        Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
            && str_starts_with($request->url(), $this->events().'/'.$draft->id.'?'));
    }

    public function test_collision_with_foreign_marker_or_diverged_projection_never_mutates_found_item(): void
    {
        $draft = $this->draft();
        $record = $draft->insertFields() + ['etag' => '"remote-v1"'];
        $foreign = $record;
        $foreign['extendedProperties']['private']['ecOriginV1'] = str_repeat('c', 64);
        $diverged = $record;
        $diverged['summary'] = 'Edited remotely';
        Http::fake([
            $this->events().'?*' => Http::response([], 409),
            $this->events().'/'.$draft->id.'?*' => Http::sequence()->push($foreign)->push($diverged)->push([], 404),
        ]);
        foreach ([CalendarTransportState::Conflict, CalendarTransportState::Conflict, CalendarTransportState::Uncertain] as $state) {
            self::assertSame($state, $this->transport->insert('token', $this->binding, self::CALENDAR, $draft)->state);
        }
        Http::assertSentCount(6);
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'PATCH');
    }

    public function test_update_requires_original_etag_and_stops_on_precondition_failure(): void
    {
        $draft = $this->draft();
        Http::fake([$this->events().'/'.$draft->id.'?*' => Http::sequence()
            ->push($draft->insertFields() + ['etag' => '"original"'])
            ->push([], 412)
            ->push($draft->insertFields() + ['etag' => '"remote-changed"'])
            ->push([], 410)]);
        self::assertSame(CalendarTransportState::Conflict, $this->transport->update('token', $this->binding, self::CALENDAR, $draft, '"original"')->state);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request): bool => $request->method() === 'PATCH'
            && $request->hasHeader('If-Match', '"original"') && $request->data() === $draft->fields());
        self::assertSame(CalendarTransportState::Conflict, $this->transport->update('token', $this->binding, self::CALENDAR, $draft, '"original"')->state);
        self::assertSame(CalendarTransportState::Gone, $this->transport->update('token', $this->binding, self::CALENDAR, $draft, '"original"')->state);
        Http::assertSentCount(4);
        Http::assertNotSent(fn (Request $request): bool => $request->method() === 'POST');
    }

    public function test_primary_alias_and_wrong_binding_do_not_send_requests(): void
    {
        self::assertSame(CalendarTransportState::Reauthorize, $this->transport->insert('token', 'wrong', self::CALENDAR, $this->draft())->state);
        try {
            $this->transport->insert('token', $this->binding, 'primary', $this->draft());
            $this->fail('primary must never be accepted as a dedicated calendar');
        } catch (InvalidArgumentException) {
            Http::assertNothingSent();
        }
    }

    public function test_rotating_binding_after_read_blocks_update_and_late_receipts(): void
    {
        $draft = $this->draft();
        Http::fake([$this->events().'/'.$draft->id.'?*' => function () use ($draft) {
            config(['integrations-google-calendar.client_id' => 'changed-fixture']);

            return Http::response($draft->insertFields() + ['etag' => '"original"']);
        }]);
        self::assertSame(CalendarTransportState::Reauthorize, $this->transport->update('token', $this->binding, self::CALENDAR, $draft, '"original"')->state);
        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $r): bool => $r->method() === 'PATCH');
    }

    public function test_update_confirms_only_fresh_owned_projection_with_valid_etag(): void
    {
        $draft = $this->draft();
        $original = $draft->insertFields() + ['etag' => '"original"'];
        $changed = $draft->insertFields() + ['etag' => '"new"'];
        Http::fake([$this->events().'/'.$draft->id.'?*' => Http::sequence()->push($original)->push($changed)->push($original)->push(['etag' => '"malformed"'])]);
        $good = $this->transport->update('token', $this->binding, self::CALENDAR, $draft, '"original"');
        self::assertSame(CalendarTransportState::Confirmed, $good->state);
        self::assertSame('"new"', $good->etag);
        self::assertSame(CalendarTransportState::Uncertain, $this->transport->update('token', $this->binding, self::CALENDAR, $draft, '"original"')->state);
        Http::assertSentCount(4);
        Http::assertSent(fn (Request $r): bool => $r->method() === 'PATCH' && $r->data() === $draft->fields() && $r->hasHeader('If-Match', '"original"'));
    }

    private function draft(): CalendarEventDraft
    {
        return CalendarEventDraft::allDay('ec'.str_repeat('a', 64), 'Synthetic calendar title', str_repeat('b', 64), '2028-02-29');
    }

    private function events(): string
    {
        return self::ROOT.'/'.rawurlencode(self::CALENDAR).'/events';
    }
}
