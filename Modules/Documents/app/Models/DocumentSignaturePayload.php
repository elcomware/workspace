<?php

namespace Modules\Documents\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $order_id
 * @property int $line_id
 * @property int|null $buyer_user_id
 * @property string $payload_id
 * @property string $template_version
 * @property string $review_reference
 * @property string $payload_digest
 * @property string $snapshot_digest
 * @property array<string,mixed>|null $private_fields
 * @property Carbon $prepared_at
 * @property Carbon $expires_at
 * @property Carbon|null $purged_at
 */
#[Fillable(['organization_id', 'order_id', 'line_id', 'buyer_user_id', 'payload_id', 'template_version', 'review_reference', 'payload_digest', 'snapshot_digest', 'private_fields', 'prepared_at', 'expires_at'])]
#[Hidden(['buyer_user_id', 'payload_id', 'template_version', 'review_reference', 'payload_digest', 'snapshot_digest', 'private_fields'])]
final class DocumentSignaturePayload extends Model
{
    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected function casts(): array
    {
        return ['private_fields' => 'encrypted:array', 'prepared_at' => 'datetime', 'expires_at' => 'datetime', 'purged_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(function (): never {
            throw new LogicException('Signature payload history is immutable; only controlled sensitive purge is supported.');
        });
        self::deleting(function (): never {
            throw new LogicException('Signature payload identity must be retained.');
        });
    }
}
