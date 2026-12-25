<?php

namespace Modules\Media\Services\Contracts;

use App\Contracts\Commerce\DigitalRelease;
use App\Contracts\Commerce\EligibleDigitalReleases;
use Modules\Media\Models\MediaDigitalRelease;
use Modules\Media\Services\DigitalReleases\PrivateReleaseEligibility;

final class DigitalReleaseDirectory implements EligibleDigitalReleases
{
    public function __construct(private readonly PrivateReleaseEligibility $eligibility) {}

    public function find(int $organizationId, int $releaseId): ?DigitalRelease
    {
        $release = MediaDigitalRelease::query()->where('organization_id', $organizationId)->whereNull('withdrawn_at')->find($releaseId);
        if (! $release instanceof MediaDigitalRelease) {
            return null;
        }
        $facts = $this->eligibility->inspect($organizationId, $release->version_id, $release->rights_id);
        if ($facts === null || ! $this->eligibility->matches($release, $facts)) {
            return null;
        }

        return new DigitalRelease($release->id, $release->organization_id, $facts->version->id, $facts->asset->id, $facts->version->revision, $facts->asset->sha256, $facts->asset->bytes, $facts->asset->media_type, $release->label);
    }
}
