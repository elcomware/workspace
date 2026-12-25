<?php

namespace Modules\Finance\Services;

use App\Contracts\Commerce\DigitalRelease;
use Modules\Finance\Models\HostedCheckoutReleaseReadinessProof;
use Modules\Finance\Models\HostedCheckoutReservation;

/** Current bounded proof reading only. Every claim independently rechecks database-only release eligibility. */
final class HostedCheckoutReleaseReadiness
{
    public static function freshnessSeconds(): ?int
    {
        $seconds = config('finance-hosted-checkout.release_readiness_seconds');

        return is_int($seconds) && $seconds >= 60 && $seconds <= 900 ? $seconds : null;
    }

    public function fresh(HostedCheckoutReservation $reservation, ReviewedCheckoutDigitalOrder $reviewed, DigitalRelease $release): ?HostedCheckoutReleaseReadinessProof
    {
        $seconds = self::freshnessSeconds();
        if ($seconds === null) {
            return null;
        }
        $proof = HostedCheckoutReleaseReadinessProof::query()->where('organization_id', $reservation->organization_id)->where('reservation_id', $reservation->id)->latest('id')->first();
        if ($proof === null || $proof->verified_at->isFuture() || $proof->verified_at->lte(now()->subSeconds($seconds))) {
            return null;
        }
        foreach (self::facts($reservation, $reviewed, $release) as $field => $value) {
            if ($proof->getAttribute($field) !== $value) {
                return null;
            }
        }

        return $proof;
    }

    /** @return array{organization_id:int,reservation_id:int,order_id:int,order_line_id:int,release_id:int,version_id:int,asset_id:int,revision:int,content_sha256:string,content_bytes:int,metadata_digest:string,snapshot_digest:string,window_digest:string} */
    public static function facts(HostedCheckoutReservation $reservation, ReviewedCheckoutDigitalOrder $reviewed, DigitalRelease $release): array
    {
        return ['organization_id' => $reservation->organization_id, 'reservation_id' => $reservation->id, 'order_id' => $reservation->order_id,
            'order_line_id' => $reservation->order_line_id, 'release_id' => $release->id, 'version_id' => $release->versionId, 'asset_id' => $release->assetId,
            'revision' => $release->revision, 'content_sha256' => $release->sha256, 'content_bytes' => $release->bytes,
            'metadata_digest' => CheckoutFileEligibility::metadataDigest($release), 'snapshot_digest' => $reviewed->window->snapshotDigest,
            'window_digest' => $reviewed->window->policyDigest];
    }
}
