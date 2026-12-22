<?php

namespace Modules\Integrations\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $generation
 * @property string|null $subject
 * @property string|null $account_email
 * @property string|null $access_token
 * @property string|null $refresh_token
 * @property Carbon|null $access_expires_at
 * @property Carbon|null $verified_at
 * @property Carbon|null $disconnected_at
 */
#[Fillable(['organization_id', 'generation', 'subject', 'account_email', 'access_token', 'refresh_token', 'access_expires_at', 'verified_at', 'disconnected_at'])]
final class GoogleDriveConnection extends Model
{
    protected $hidden = ['subject', 'account_email', 'access_token', 'refresh_token'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'access_expires_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
            'disconnected_at' => 'immutable_datetime',
        ];
    }
}
