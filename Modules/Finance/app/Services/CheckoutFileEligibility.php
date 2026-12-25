<?php

namespace Modules\Finance\Services;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Commerce\DigitalRelease;
use App\Contracts\Commerce\EligibleDigitalReleases;

/** Database-only exact release metadata; physical byte readiness is separate. */
final class CheckoutFileEligibility
{
    public function __construct(private readonly EligibleDigitalReleases $releases) {}

    public function resolve(ReviewedCheckoutDigitalOrder $reviewed): ?DigitalRelease
    {
        $accepted = $reviewed->accepted;
        $release = $accepted->release;
        if (! in_array($reviewed->kind, [FulfilmentKind::Software, FulfilmentKind::Template], true) || $release === null
            || $release->organizationId !== $accepted->order->organizationId || $release->id < 1 || $release->versionId < 1 || $release->assetId < 1 || $release->revision < 1
            || $release->bytes < 1 || preg_match('/\A[a-f0-9]{64}\z/', $release->sha256) !== 1 || $accepted->capability !== null
            || $accepted->durationDays !== null || $accepted->generationQuota !== null || $accepted->outputFormat !== null) {
            return null;
        }
        $current = $this->releases->findDatabaseMetadata($accepted->order->organizationId, $release->id);

        return $current !== null && get_object_vars($current) === get_object_vars($release) ? $current : null;
    }

    public static function metadataDigest(DigitalRelease $release): string
    {
        return hash('sha256', json_encode(['hosted_checkout_release_metadata_v1', get_object_vars($release)], JSON_THROW_ON_ERROR));
    }
}
