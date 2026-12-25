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
 * @property string|null $token_hash
 * @property string $offer_code
 * @property string $currency
 * @property string $snapshot_digest
 * @property string $locale
 * @property Carbon $issued_at
 * @property Carbon $expires_at
 * @property Carbon|null $superseded_at
 * @property Carbon|null $verified_at
 * @property string|null $session_hash
 * @property Carbon|null $registration_resolved_at
 * @property string|null $registration_outcome
 * @property int|null $registered_user_id
 * @property string|null $account_consent_version
 * @property Carbon|null $sensitive_cleared_at
 * @property Carbon|null $session_expires_at
 */
#[Fillable(['organization_id', 'review_id', 'challenge_id', 'email_fingerprint', 'email_destination', 'token_hash', 'offer_code', 'currency', 'snapshot_digest', 'locale', 'issued_at', 'expires_at', 'superseded_at', 'verified_at', 'session_hash', 'session_expires_at'])]
#[Hidden(['email_fingerprint', 'email_destination', 'token_hash', 'snapshot_digest', 'session_hash'])]
final class CommerceGuestChallenge extends Model
{
    /** @return array<string,string> */
    protected function casts(): array
    {
        return ['email_destination' => 'encrypted', 'issued_at' => 'datetime', 'expires_at' => 'datetime', 'superseded_at' => 'datetime', 'verified_at' => 'datetime', 'session_expires_at' => 'datetime', 'registration_resolved_at' => 'datetime', 'sensitive_cleared_at' => 'datetime'];
    }

    public function pending(): bool
    {
        return $this->sensitive_cleared_at === null && $this->superseded_at === null && $this->verified_at === null && $this->issued_at->lte(now()) && $this->expires_at->gt(now());
    }

    protected static function booted(): void
    {
        self::updating(static function (self $challenge): void {
            $keys = array_keys($challenge->getDirty());
            $pending = $challenge->getOriginal('verified_at') === null && $challenge->getOriginal('superseded_at') === null && $challenge->getOriginal('sensitive_cleared_at') === null;
            $cleared = $challenge->email_destination === null && $challenge->token_hash === null && $challenge->session_hash === null && $challenge->sensitive_cleared_at !== null;
            $superseded = $challenge->getOriginal('verified_at') === null && $challenge->getOriginal('superseded_at') === null && $challenge->superseded_at !== null && $challenge->superseded_at->gte($challenge->issued_at) && $cleared && ($challenge->getOriginal('sensitive_cleared_at') === null || ! $challenge->isDirty('sensitive_cleared_at')) && array_diff($keys, ['superseded_at', 'email_destination', 'token_hash', 'session_hash', 'sensitive_cleared_at', 'updated_at']) === [];
            $verified = $pending && $challenge->verified_at !== null && $challenge->verified_at->gte($challenge->issued_at) && $challenge->verified_at->lt($challenge->expires_at) && $challenge->session_hash !== null && $challenge->session_expires_at !== null && $challenge->session_expires_at->gt($challenge->verified_at) && $challenge->token_hash === null && array_diff($keys, ['verified_at', 'token_hash', 'session_hash', 'session_expires_at', 'updated_at']) === [];
            $resolved = $challenge->getOriginal('registration_resolved_at') === null && $challenge->getOriginal('sensitive_cleared_at') === null && $challenge->verified_at !== null && $challenge->registration_resolved_at !== null && $challenge->registration_resolved_at->gte($challenge->verified_at) && $challenge->session_expires_at !== null && $challenge->registration_resolved_at->lt($challenge->session_expires_at) && $challenge->account_consent_version !== null && (($challenge->registration_outcome === 'created' && $challenge->registered_user_id !== null) || ($challenge->registration_outcome === 'sign_in_required' && $challenge->registered_user_id === null)) && $cleared && array_diff($keys, ['registration_resolved_at', 'registration_outcome', 'registered_user_id', 'account_consent_version', 'email_destination', 'token_hash', 'session_hash', 'sensitive_cleared_at', 'updated_at']) === [];
            $expired = $challenge->getOriginal('sensitive_cleared_at') === null && ($challenge->superseded_at !== null || ($challenge->session_expires_at ?? $challenge->expires_at)->lte(now())) && $cleared && array_diff($keys, ['email_destination', 'token_hash', 'session_hash', 'sensitive_cleared_at', 'updated_at']) === [];
            if (! $superseded && ! $verified && ! $resolved && ! $expired) {
                throw new LogicException('Invalid guest proof transition.');
            }
        });
        self::deleting(static fn () => throw new LogicException('Guest proof history is immutable.'));
    }
}
