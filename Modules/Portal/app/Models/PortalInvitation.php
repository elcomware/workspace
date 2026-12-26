<?php

namespace Modules\Portal\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $project_id
 * @property int $contact_id
 * @property int $user_id
 * @property int $invited_by
 * @property string $issuer_permission
 * @property string $email
 * @property string $token_hash
 * @property bool $can_approve
 * @property Carbon $expires_at
 * @property Carbon|null $access_expires_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $revoked_at
 */
#[Fillable(['organization_id', 'project_id', 'contact_id', 'user_id', 'invited_by', 'issuer_permission', 'email', 'token_hash', 'can_approve', 'expires_at', 'access_expires_at', 'accepted_at', 'revoked_at'])]
#[Hidden(['token_hash'])]
final class PortalInvitation extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'can_approve' => 'boolean',
            'expires_at' => 'datetime',
            'access_expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null
            && $this->expires_at->isFuture()
            && ($this->access_expires_at === null || $this->access_expires_at->isFuture());
    }
}
