<?php

namespace Modules\Portal\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $review_id
 * @property string $challenge_id
 * @property string $email_fingerprint
 * @property string|null $email_destination
 * @property string $token_hash
 * @property string $offer_code
 * @property string $currency
 * @property string $snapshot_digest
 * @property string $locale
 * @property Carbon $issued_at
 * @property Carbon $expires_at
 * @property Carbon|null $superseded_at
 * @property Carbon|null $verified_at
 * @property string|null $session_hash
 * @property Carbon|null $session_expires_at
 */
#[Fillable(['organization_id', 'review_id', 'challenge_id', 'email_fingerprint', 'email_destination', 'token_hash', 'offer_code', 'currency', 'snapshot_digest', 'locale', 'issued_at', 'expires_at', 'superseded_at', 'verified_at', 'session_hash', 'session_expires_at'])]
#[Hidden(['email_fingerprint', 'email_destination', 'token_hash', 'snapshot_digest', 'session_hash'])]
final class CommerceGuestChallenge extends Model
{
    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['email_destination' => 'encrypted', 'issued_at' => 'datetime', 'expires_at' => 'datetime', 'superseded_at' => 'datetime', 'verified_at' => 'datetime', 'session_expires_at' => 'datetime'];
    }

    public function pending(): bool
    {
        return $this->superseded_at === null && $this->verified_at === null && $this->issued_at->lte(now()) && $this->expires_at->gt(now());
    }

    protected static function booted(): void
    {
        self::updating(static function (self $challenge): void {
            if ($challenge->getOriginal('verified_at') !== null || $challenge->getOriginal('superseded_at') !== null) {
                throw new LogicException('Guest proof history is immutable.');
            }
            $keys = array_keys($challenge->getDirty());
            $superseded = $challenge->superseded_at !== null && $challenge->superseded_at->gte($challenge->issued_at) && $challenge->verified_at === null && $challenge->email_destination === null && array_diff($keys, ['superseded_at', 'email_destination', 'updated_at']) === [];
            $verified = $challenge->verified_at !== null && $challenge->verified_at->gte($challenge->issued_at) && $challenge->verified_at->lt($challenge->expires_at) && $challenge->superseded_at === null && $challenge->session_hash !== null && $challenge->session_expires_at !== null && $challenge->session_expires_at->gt($challenge->verified_at) && array_diff($keys, ['verified_at', 'session_hash', 'session_expires_at', 'updated_at']) === [];
            if (! $superseded && ! $verified) {
                throw new LogicException('Invalid guest proof transition.');
            }
        });
        self::deleting(static fn () => throw new LogicException('Guest proof history is immutable.'));
    }
}
