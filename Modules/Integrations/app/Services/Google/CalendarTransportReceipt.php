<?php

namespace Modules\Integrations\Services\Google;

final readonly class CalendarTransportReceipt
{
    public function __construct(
        public CalendarTransportState $state,
        public ?string $calendarId = null,
        public ?string $etag = null,
    ) {}
}
