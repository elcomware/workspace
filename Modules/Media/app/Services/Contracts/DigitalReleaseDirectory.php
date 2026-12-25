<?php

namespace Modules\Media\Services\Contracts;

use App\Contracts\Commerce\DigitalRelease;
use App\Contracts\Commerce\EligibleDigitalReleases;
use Modules\Media\Models\MediaDigitalRelease;
use Modules\Media\Services\DigitalReleases\PrivateReleaseEligibility;
use Modules\Media\Services\DigitalReleases\PrivateReleaseFacts;

final class DigitalReleaseDirectory implements EligibleDigitalReleases
{
    public function __construct(private readonly PrivateReleaseEligibility $eligibility) {}

    public function find(int $organizationId, int $releaseId): ?DigitalRelease
    {
        $resolved = $this->resolve($organizationId, $releaseId);

        return $resolved === null ? null : $this->describe(...$resolved);
    }

    public function findDatabaseMetadata(int $organizationId, int $releaseId): ?DigitalRelease
    {
        $resolved = $this->resolve($organizationId, $releaseId, checkObjectAvailability: false);

        return $resolved === null ? null : $this->describe(...$resolved);
    }

    public function verifyStoredBytes(int $organizationId, int $releaseId): ?DigitalRelease
    {
        $resolved = $this->resolve($organizationId, $releaseId);
        if ($resolved === null || ! $this->eligibility->verifiesBytes($resolved[1]->asset) || ! $this->eligibility->verifiesBytes($resolved[1]->evidence)) {
            return null;
        }
        $before = $this->describe(...$resolved);
        $after = $this->find($organizationId, $releaseId);

        return $after !== null && get_object_vars($after) === get_object_vars($before) ? $after : null;
    }

    /** Internal checked release facts for same-byte preparation, never a permission by itself. */
    public function resolvePinned(DigitalRelease $pin): ?PrivateReleaseFacts
    {
        $resolved = $this->resolve($pin->organizationId, $pin->id);

        return $resolved !== null && get_object_vars($this->describe(...$resolved)) === get_object_vars($pin)
            ? $resolved[1] : null;
    }

    /** @return array{MediaDigitalRelease,PrivateReleaseFacts}|null */
    private function resolve(int $organizationId, int $releaseId, bool $checkObjectAvailability = true): ?array
    {
        $release = MediaDigitalRelease::query()->where('organization_id', $organizationId)->whereNull('withdrawn_at')->find($releaseId);
        if (! $release instanceof MediaDigitalRelease) {
            return null;
        }
        $facts = $checkObjectAvailability
            ? $this->eligibility->inspect($organizationId, $release->version_id, $release->rights_id)
            : $this->eligibility->inspectDatabaseMetadata($organizationId, $release->version_id, $release->rights_id);
        if ($facts === null || ! $this->eligibility->matches($release, $facts)) {
            return null;
        }

        return [$release, $facts];
    }

    private function describe(MediaDigitalRelease $release, PrivateReleaseFacts $facts): DigitalRelease
    {
        return new DigitalRelease($release->id, $release->organization_id, $facts->version->id, $facts->asset->id, $facts->version->revision, $facts->asset->sha256, $facts->asset->bytes, $facts->asset->media_type, $release->label);
    }
}
