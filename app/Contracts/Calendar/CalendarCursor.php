<?php

namespace App\Contracts\Calendar;

final readonly class CalendarCursor
{
    public function __construct(
        public int $organizationId,
        public int $membershipId,
        public string $first,
        public string $last,
        public string $date,
        public CalendarKind $kind,
        public int $id,
    ) {}

    /** @return array{string, string, int} */
    public function order(): array
    {
        return [$this->date, $this->kind->value, $this->id];
    }
}
