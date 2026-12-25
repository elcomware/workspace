<?php

namespace Modules\Media\Services\DigitalReleases;

use Modules\Media\Models\Asset;
use Modules\Media\Models\MediaRight;
use Modules\Media\Models\MediaScan;
use Modules\Media\Models\MediaVersion;

/** Internal evidence only; never serialize the private storage models. */
final readonly class PrivateReleaseFacts
{
    public function __construct(
        public MediaVersion $version,
        public Asset $asset,
        public MediaRight $right,
        public MediaVersion $evidenceVersion,
        public Asset $evidence,
        public MediaScan $scan,
        public string $contentFingerprint,
        public string $rightsFingerprint,
        public string $scanFingerprint,
    ) {}
}
