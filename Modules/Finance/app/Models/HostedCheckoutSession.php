<?php

namespace Modules\Finance\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Protected opaque provider session; never a payment or public URL projection.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $reservation_id
 * @property string $lookup_hmac
 * @property string $external_reference
 * @property string $hosted_url
 * @property string|null $hosted_url_binding
 * @property Carbon $recorded_at
 */
#[Fillable(['organization_id', 'reservation_id', 'lookup_hmac', 'external_reference', 'hosted_url', 'hosted_url_binding', 'recorded_at'])]
final class HostedCheckoutSession extends Model
{
    public $timestamps = false;

    protected $hidden = ['lookup_hmac', 'external_reference', 'hosted_url', 'hosted_url_binding'];

    protected function casts(): array
    {
        return ['external_reference' => 'encrypted', 'hosted_url' => 'encrypted', 'recorded_at' => 'datetime'];
    }
}
