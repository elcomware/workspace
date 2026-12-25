<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Immutable internal byte verification of one exact approved release and reservation.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $reservation_id
 * @property int $order_id
 * @property int $order_line_id
 * @property int $release_id
 * @property int $version_id
 * @property int $asset_id
 * @property int $revision
 * @property string $content_sha256
 * @property int $content_bytes
 * @property string $metadata_digest
 * @property string $snapshot_digest
 * @property string $window_digest
 * @property Carbon $verified_at
 */
#[Fillable(['organization_id', 'reservation_id', 'order_id', 'order_line_id', 'release_id', 'version_id', 'asset_id', 'revision', 'content_sha256', 'content_bytes', 'metadata_digest', 'snapshot_digest', 'window_digest', 'verified_at'])]
final class HostedCheckoutReleaseReadinessProof extends Model
{
    protected $table = 'hosted_checkout_release_readiness';

    public $timestamps = false;

    protected $hidden = ['release_id', 'version_id', 'asset_id', 'content_sha256', 'metadata_digest', 'snapshot_digest', 'window_digest'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(static fn () => throw new LogicException('Checkout release readiness history is immutable.'));
        self::deleting(static fn () => throw new LogicException('Checkout release readiness history is immutable.'));
    }
}
