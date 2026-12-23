<?php

namespace Modules\Integrations\Services\Google;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final readonly class CalendarEventDraft
{
    private const string PROPERTY = 'ecOriginV1';

    private function __construct(
        public string $id,
        private string $summary,
        private string $marker,
        private string $start,
        private string $end,
        public bool $allDay,
    ) {
        if (preg_match('/\Aec[0-9a-f]{64}\z/', $id) !== 1
            || preg_match('/\A[0-9a-f]{64}\z/', $marker) !== 1
            || ! mb_check_encoding($summary, 'UTF-8') || mb_strlen($summary) < 1 || mb_strlen($summary) > 180
            || preg_match('/\p{Cc}/u', $summary) !== 0) {
            throw new InvalidArgumentException('Invalid calendar event projection.');
        }
    }

    public static function allDay(string $id, string $summary, string $marker, string $date): self
    {
        if (preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $date) !== 1) {
            throw new InvalidArgumentException('Invalid all-day calendar date.');
        }
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
        if ($day === false || $day->format('Y-m-d') !== $date || $date < '0001-01-01' || $date >= '9999-12-31') {
            throw new InvalidArgumentException('Invalid all-day calendar date.');
        }

        return new self($id, trim($summary), $marker, $date, $day->add(new DateInterval('P1D'))->format('Y-m-d'), true);
    }

    public static function timed(string $id, string $summary, string $marker, DateTimeImmutable $start, DateTimeImmutable $end): self
    {
        if ($end <= $start || $start->format('u') !== '000000' || $end->format('u') !== '000000') {
            throw new InvalidArgumentException('Invalid timed calendar interval.');
        }
        $utc = new DateTimeZone('UTC');
        $first = $start->setTimezone($utc)->format('Y-m-d\TH:i:s\Z');
        $last = $end->setTimezone($utc)->format('Y-m-d\TH:i:s\Z');
        if (strlen($first) !== 20 || strlen($last) !== 20 || $first < '0001-01-01' || $last < '0001-01-01') {
            throw new InvalidArgumentException('Unsupported timed calendar year.');
        }

        return new self($id, trim($summary), $marker, $first, $last, false);
    }

    /** @return array{summary:string,start:array{date:string}|array{dateTime:string},end:array{date:string}|array{dateTime:string}} */
    public function fields(): array
    {
        return [
            'summary' => $this->summary,
            'start' => $this->allDay ? ['date' => $this->start] : ['dateTime' => $this->start],
            'end' => $this->allDay ? ['date' => $this->end] : ['dateTime' => $this->end],
        ];
    }

    /** @return array{id:string,summary:string,start:array{date:string}|array{dateTime:string},end:array{date:string}|array{dateTime:string},extendedProperties:array{private:array{ecOriginV1:string}}} */
    public function insertFields(): array
    {
        return ['id' => $this->id, 'extendedProperties' => ['private' => [self::PROPERTY => $this->marker]]] + $this->fields();
    }

    public function owns(mixed $data): bool
    {
        return is_array($data) && ($data['id'] ?? null) === $this->id && ($data['status'] ?? null) !== 'cancelled'
            && is_array($data['extendedProperties'] ?? null) && is_array($data['extendedProperties']['private'] ?? null)
            && ($data['extendedProperties']['private'][self::PROPERTY] ?? null) === $this->marker;
    }

    public function sameMode(mixed $data): bool
    {
        return is_array($data) && $this->mode($data['start'] ?? null) && $this->mode($data['end'] ?? null);
    }

    public function sameProjection(mixed $data): bool
    {
        return is_array($data) && $this->owns($data) && ($data['summary'] ?? null) === $this->summary
            && $this->matches($data['start'] ?? null, $this->start) && $this->matches($data['end'] ?? null, $this->end);
    }

    private function mode(mixed $part): bool
    {
        return is_array($part) && ($this->allDay
            ? is_string($part['date'] ?? null) && ! array_key_exists('dateTime', $part)
            : is_string($part['dateTime'] ?? null) && ! array_key_exists('date', $part));
    }

    private function matches(mixed $part, string $expected): bool
    {
        if (! is_array($part) || ! $this->mode($part)) {
            return false;
        }
        if ($this->allDay) {
            return $part['date'] === $expected;
        }
        $value = $part['dateTime'];
        if (! is_string($value) || preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:\.0{1,6})?(?:Z|[+-](?:[01][0-9]|2[0-3]):[0-5][0-9])\z/', $value) !== 1) {
            return false;
        }
        try {
            $date = new DateTimeImmutable($value);
            $errors = DateTimeImmutable::getLastErrors();

            return ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
                && $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z') === $expected;
        } catch (\Exception) {
            return false;
        }
    }
}
