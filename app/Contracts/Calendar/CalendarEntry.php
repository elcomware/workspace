<?php

namespace App\Contracts\Calendar;

final readonly class CalendarEntry
{
    public function __construct(
        public CalendarKind $kind,
        public int $id,
        public string $date,
        public string $title,
        public ?string $href = null,
        public ?string $timezone = null,
        public ?string $startUtc = null,
        public ?string $endUtc = null,
        public ?int $occurrenceVersion = null,
    ) {}

    /** @return array{string, string, int} */
    public function order(): array
    {
        return [$this->date, $this->kind->value, $this->id];
    }
}
