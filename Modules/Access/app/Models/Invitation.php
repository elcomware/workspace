<?php

namespace Modules\Access\Models;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $email
 * @property int $role_id
 * @property int|null $unit_id
 * @property int|null $team_id
 * @property string|null $scoped_token_hash
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $scheduled_expires_at
 * @property Carbon|null $revoked_at
 * @property int|null $revoked_by
 * @property string|null $revocation_reason
 * @property int $invited_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['organization_id', 'email', 'role_id', 'token_hash', 'expires_at', 'accepted_at', 'invited_by', 'revoked_at', 'scheduled_expires_at', 'revoked_by', 'revocation_reason', 'unit_id', 'team_id', 'scoped_token_hash'])]
#[Hidden(['token_hash', 'scoped_token_hash'])]
class Invitation extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
            'scheduled_expires_at' => 'datetime',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeMatchingToken(Builder $query, string $hash): void
    {
        $query->where(fn ($q) => $q->where(fn ($legacy) => $legacy->whereNull('scoped_token_hash')->where('token_hash', $hash))->orWhere('scoped_token_hash', $hash));
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'invited_by');
    }
}
