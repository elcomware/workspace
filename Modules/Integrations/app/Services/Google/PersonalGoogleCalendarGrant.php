<?php

namespace Modules\Integrations\Services\Google;

final readonly class PersonalGoogleCalendarGrant
{
    public function __construct(
        #[\SensitiveParameter] public string $accessToken,
        #[\SensitiveParameter] public ?string $refreshToken,
        public int $expiresIn,
    ) {}
}
