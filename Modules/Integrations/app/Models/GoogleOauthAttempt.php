<?php

namespace Modules\Integrations\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $organization_id
 * @property int $membership_id
 * @property int $generation
 * @property string $session_digest
 * @property string|null $verifier
 * @property Carbon $expires_at
 * @property Carbon|null $consumed_at
 */
#[Fillable(['organization_id', 'membership_id', 'state_digest', 'session_digest', 'generation', 'verifier', 'expires_at', 'consumed_at'])]
final class GoogleOauthAttempt extends Model
{
    protected $hidden = ['state_digest', 'session_digest', 'verifier'];

    protected function casts(): array
    {
        return ['verifier' => 'encrypted', 'expires_at' => 'immutable_datetime', 'consumed_at' => 'immutable_datetime'];
    }
}
