<?php

namespace Modules\Integrations\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $membership_id
 * @property int $generation
 * @property int|null $grant_generation
 * @property string|null $attempt_client_binding
 * @property string|null $grant_client_binding
 * @property string|null $subject
 * @property string|null $account_email
 * @property string|null $access_token
 * @property string|null $refresh_token
 * @property Carbon|null $access_expires_at
 * @property Carbon|null $verified_at
 * @property string|null $state_digest
 * @property string|null $session_digest
 * @property string|null $verifier
 * @property Carbon|null $attempt_expires_at
 */
#[Fillable(['organization_id', 'membership_id', 'generation', 'grant_generation', 'attempt_client_binding', 'grant_client_binding', 'subject', 'account_email', 'access_token', 'refresh_token', 'access_expires_at', 'verified_at', 'state_digest', 'session_digest', 'verifier', 'attempt_expires_at'])]
final class PersonalGoogleCalendarConnection extends Model
{
    protected $hidden = ['grant_generation', 'attempt_client_binding', 'grant_client_binding', 'subject', 'account_email', 'access_token', 'refresh_token', 'state_digest', 'session_digest', 'verifier'];

    protected function casts(): array
    {
        return [
            'generation' => 'integer',
            'grant_generation' => 'integer',
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'verifier' => 'encrypted',
            'access_expires_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
            'attempt_expires_at' => 'immutable_datetime',
        ];
    }
}
