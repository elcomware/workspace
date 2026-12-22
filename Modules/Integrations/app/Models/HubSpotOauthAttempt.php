<?php

namespace Modules\Integrations\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $organization_id
 * @property int $membership_id
 * @property bool $company_read
 * @property int $generation
 * @property string $session_digest
 * @property Carbon $expires_at
 * @property Carbon|null $consumed_at
 */
#[Fillable(['organization_id', 'membership_id', 'state_digest', 'session_digest', 'generation', 'company_read', 'expires_at', 'consumed_at'])]
final class HubSpotOauthAttempt extends Model
{
    protected $table = 'hubspot_oauth_attempts';

    protected $hidden = ['state_digest', 'session_digest'];

    protected function casts(): array
    {
        return ['company_read' => 'boolean', 'expires_at' => 'immutable_datetime', 'consumed_at' => 'immutable_datetime'];
    }
}
