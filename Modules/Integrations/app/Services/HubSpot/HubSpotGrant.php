<?php

namespace Modules\Integrations\Services\HubSpot;

final readonly class HubSpotGrant
{
    public function __construct(
        #[\SensitiveParameter] public string $accessToken,
        #[\SensitiveParameter] public string $refreshToken,
        public int $expiresIn,
        public int $portalId,
    ) {}
}
