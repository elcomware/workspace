<?php

namespace Modules\Integrations\Services\Google;

/** All entrances, including queued execution, must check the deployed switch again. */
final class PersonalCalendarActivation
{
    public function enabled(): bool
    {
        return config('integrations-google-calendar.enabled') === true;
    }

    public function requireEnabled(): void
    {
        abort_unless($this->enabled(), 404);
    }
}
