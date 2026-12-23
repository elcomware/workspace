<?php

namespace Modules\Integrations\Services\Google;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

/** Provider transport only. No retry, provisioning claims or persistence. */
final class PersonalGoogleCalendarTransport
{
    private const string BASE = 'https://www.googleapis.com/calendar/v3/calendars';

    private const string EVENT_FIELDS = 'id,etag,status,summary,start,end,extendedProperties/private';

    public function __construct(private readonly PersonalGoogleCalendarOAuth $oauth) {}

    /** Caller must already hold a durably committed, single-use provisioning claim. */
    public function createSecondary(
        #[\SensitiveParameter] string $access,
        #[\SensitiveParameter] string $binding,
        ?\Closure $beforeRequest = null,
    ): CalendarTransportReceipt {
        if (! $this->bound($binding)) {
            return new CalendarTransportReceipt(CalendarTransportState::Reauthorize);
        }
        try {
            $beforeRequest?->__invoke();
            $response = $this->request($access)->withQueryParameters(['fields' => 'id'])
                ->post(self::BASE, ['summary' => 'Elcomware Workspace Tasks', 'timeZone' => 'UTC']);
        } catch (ConnectionException) {
            return new CalendarTransportReceipt(CalendarTransportState::NeedsReview);
        }
        $id = $response->successful() ? $response->json('id') : null;

        return $this->bound($binding) && is_string($id) && self::calendarId($id)
            ? new CalendarTransportReceipt(CalendarTransportState::Confirmed, calendarId: $id)
            : new CalendarTransportReceipt(CalendarTransportState::NeedsReview);
    }

    public function insert(
        #[\SensitiveParameter] string $access,
        #[\SensitiveParameter] string $binding,
        string $calendarId,
        CalendarEventDraft $draft,
        ?\Closure $beforeRequest = null,
    ): CalendarTransportReceipt {
        $events = $this->eventsUrl($calendarId);
        if (! $this->bound($binding)) {
            return new CalendarTransportReceipt(CalendarTransportState::Reauthorize);
        }
        try {
            $beforeRequest?->__invoke();
            $response = $this->request($access)->withQueryParameters($this->writeQuery())->post($events, $draft->insertFields());
            if (! $this->bound($binding)) {
                return new CalendarTransportReceipt(CalendarTransportState::Uncertain);
            }
            if ($response->status() === 409) {
                $beforeRequest?->__invoke();
                $found = $this->request($access)->withQueryParameters(['fields' => self::EVENT_FIELDS])->get($events.'/'.$draft->id);
                if (! $this->bound($binding)) {
                    return new CalendarTransportReceipt(CalendarTransportState::Uncertain);
                }
                if (in_array($found->status(), [404, 410], true)) {
                    return new CalendarTransportReceipt(CalendarTransportState::Uncertain);
                }

                return $found->successful() ? $this->verify($found, $draft, CalendarTransportState::Conflict) : $this->readFailure($found);
            }

            return $response->successful() ? $this->verify($response, $draft, CalendarTransportState::Uncertain) : $this->readFailure($response);
        } catch (ConnectionException) {
            return new CalendarTransportReceipt(CalendarTransportState::Retryable);
        }
    }

    public function update(
        #[\SensitiveParameter] string $access,
        #[\SensitiveParameter] string $binding,
        string $calendarId,
        CalendarEventDraft $draft,
        string $expectedEtag,
        ?\Closure $beforeRequest = null,
    ): CalendarTransportReceipt {
        $url = $this->eventsUrl($calendarId).'/'.$draft->id;
        if (! self::etag($expectedEtag)) {
            return new CalendarTransportReceipt(CalendarTransportState::Conflict);
        }
        if (! $this->bound($binding)) {
            return new CalendarTransportReceipt(CalendarTransportState::Reauthorize);
        }
        try {
            $beforeRequest?->__invoke();
            $found = $this->request($access)->withQueryParameters(['fields' => self::EVENT_FIELDS])->get($url);
        } catch (ConnectionException) {
            return new CalendarTransportReceipt(CalendarTransportState::Retryable);
        }
        if (! $found->successful()) {
            return $this->readFailure($found);
        }
        $body = $found->json();
        if (is_array($body) && ($body['status'] ?? null) === 'cancelled') {
            return new CalendarTransportReceipt(CalendarTransportState::Gone);
        }
        if (! is_array($body) || ! $draft->owns($body) || ! $draft->sameMode($body) || ($body['etag'] ?? null) !== $expectedEtag) {
            return new CalendarTransportReceipt(CalendarTransportState::Conflict);
        }
        if (! $this->bound($binding)) {
            return new CalendarTransportReceipt(CalendarTransportState::Reauthorize);
        }
        try {
            $beforeRequest?->__invoke();
            $response = $this->request($access)->withQueryParameters($this->writeQuery())
                ->withHeaders(['If-Match' => $expectedEtag])->patch($url, $draft->fields());
        } catch (ConnectionException) {
            return new CalendarTransportReceipt(CalendarTransportState::Uncertain);
        }
        if (! $this->bound($binding)) {
            return new CalendarTransportReceipt(CalendarTransportState::Uncertain);
        }
        if ($response->successful()) {
            return $this->verify($response, $draft, CalendarTransportState::Uncertain);
        }

        return match ($response->status()) {
            401 => new CalendarTransportReceipt(CalendarTransportState::Reauthorize),
            403 => new CalendarTransportReceipt(CalendarTransportState::Denied),
            404, 410 => new CalendarTransportReceipt(CalendarTransportState::Gone),
            409, 412 => new CalendarTransportReceipt(CalendarTransportState::Conflict),
            default => new CalendarTransportReceipt(CalendarTransportState::Uncertain),
        };
    }

    private function verify(Response $response, CalendarEventDraft $draft, CalendarTransportState $otherwise): CalendarTransportReceipt
    {
        $body = $response->json();
        $etag = is_array($body) ? ($body['etag'] ?? null) : null;

        return is_string($etag) && self::etag($etag) && $draft->sameProjection($body)
            ? new CalendarTransportReceipt(CalendarTransportState::Confirmed, etag: $etag)
            : new CalendarTransportReceipt($otherwise);
    }

    private function readFailure(Response $response): CalendarTransportReceipt
    {
        return new CalendarTransportReceipt(match (true) {
            $response->status() === 401 => CalendarTransportState::Reauthorize,
            $response->status() === 403 => CalendarTransportState::Denied,
            in_array($response->status(), [404, 410], true) => CalendarTransportState::Gone,
            in_array($response->status(), [409, 412], true) => CalendarTransportState::Conflict,
            in_array($response->status(), [408, 429], true) || $response->serverError() => CalendarTransportState::Retryable,
            default => CalendarTransportState::Uncertain,
        });
    }

    /** @return array{sendUpdates:string,fields:string} */
    private function writeQuery(): array
    {
        return ['sendUpdates' => 'none', 'fields' => self::EVENT_FIELDS];
    }

    /** @phpstan-impure */
    private function bound(#[\SensitiveParameter] string $binding): bool
    {
        $current = $this->oauth->clientBinding();

        return $current !== null && hash_equals($current, $binding);
    }

    private function request(#[\SensitiveParameter] string $access): PendingRequest
    {
        if (preg_match('/\A[!-~]{1,4096}\z/', $access) !== 1) {
            throw new InvalidArgumentException('Invalid calendar access token.');
        }

        return Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(7)->withToken($access);
    }

    private static function etag(string $value): bool
    {
        return preg_match('/\A"[!#-\x5b\x5d-\x7e]{1,240}"\z/', $value) === 1;
    }

    private static function calendarId(string $value): bool
    {
        // Accept dedicated secondary calendar addresses, never alias "primary" or arbitrary URL segments.
        return strlen($value) <= 254
            && preg_match('/\A[a-zA-Z0-9_+.-]{1,128}@[a-zA-Z0-9][a-zA-Z0-9.-]{1,124}\z/', $value) === 1;
    }

    private function eventsUrl(string $id): string
    {
        if (! self::calendarId($id)) {
            throw new InvalidArgumentException('Invalid dedicated calendar identifier.');
        }

        return self::BASE.'/'.rawurlencode($id).'/events';
    }
}
