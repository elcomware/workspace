<?php

namespace Modules\Portal\Services;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Catalogue\PurchaseMode;
use App\Contracts\Commerce\VerifiedEmailFingerprint;
use App\Models\Organization;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Modules\Portal\Models\CommerceGuestChallenge;
use Modules\Portal\Notifications\CommerceGuestVerification;
use Modules\Portal\Services\Commerce\VerifiedGuestProof;

/** Internal mail-proof only, no User lookup/creation or auth. Future controller must use trusted ingress IP and server review UUID. */
final class CommerceGuestChallenges
{
    private const int MAIL_TTL_MINUTES = 30;

    private const int SESSION_TTL_MINUTES = 15;

    public function __construct(private readonly PreparedDigitalOffers $offers, private readonly AuditTrail $audit) {}

    /** Uniform no-data response, including disabled, invalid, throttled and existing/new address. */
    public function request(Organization $org, string $reviewId, string $publicCode, string $currency, string $digest, #[\SensitiveParameter] string $email, string $locale, #[\SensitiveParameter] string $trustedClientIp): void
    {
        if (! $this->guestEnabled() || ! self::uuid($reviewId) || ! self::hex($digest) || ! in_array($locale, ['en', 'fr'], true) || ! self::ip($trustedClientIp)) {
            return;
        }
        $destination = Str::lower(trim($email));
        $fingerprint = VerifiedEmailFingerprint::for($destination);
        if ($fingerprint === null || RateLimiter::hit('commerce-guest-request-ip:'.$org->id.':'.hash('sha256', $trustedClientIp), 3600) > 20 || RateLimiter::hit('commerce-guest-request-recipient:'.$org->id.':'.$fingerprint, 3600) > 4 || ! $this->currentOffer($org->id, $publicCode, $currency, $digest)) {
            return;
        }
        DB::transaction(function () use ($org, $reviewId, $publicCode, $currency, $digest, $destination, $fingerprint, $locale): void {
            if (Organization::query()->whereKey($org->id)->lockForUpdate()->first() === null) {
                return;
            }
            if (CommerceGuestChallenge::query()->where('organization_id', $org->id)->where('review_id', $reviewId)->whereNotNull('verified_at')->where('session_expires_at', '>', now())->exists()) {
                return;
            }
            $prior = CommerceGuestChallenge::query()->where('organization_id', $org->id)->where('review_id', $reviewId)->whereNull('superseded_at')->whereNull('verified_at')->lockForUpdate()->first();
            if ($prior !== null) {
                $prior->forceFill(['superseded_at' => now(), 'email_destination' => null, 'token_hash' => null, 'session_hash' => null, 'sensitive_cleared_at' => $prior->sensitive_cleared_at ?? now()])->save();
                $this->audit->record($org, null, 'commerce.guest.superseded', 'commerce_guest_challenge', $prior->id);
            }
            $token = bin2hex(random_bytes(32));
            $issued = now();
            $challenge = CommerceGuestChallenge::create([
                'organization_id' => $org->id, 'review_id' => $reviewId, 'challenge_id' => (string) Str::uuid(), 'email_fingerprint' => $fingerprint,
                'email_destination' => $destination, 'token_hash' => hash('sha256', $token), 'offer_code' => $publicCode, 'currency' => $currency,
                'snapshot_digest' => $digest, 'locale' => $locale, 'issued_at' => $issued, 'expires_at' => $issued->copy()->addMinutes(self::MAIL_TTL_MINUTES),
            ]);
            $this->audit->record($org, null, 'commerce.guest.requested', 'commerce_guest_challenge', $challenge->id);
            Notification::route('mail', $destination)->notify((new CommerceGuestVerification($org->id, $challenge->challenge_id, $token))->locale($locale));
        });
    }

    /** An explicit future CSRF-protected POST only. No GET redemption or automatic authentication. */
    public function verify(Organization $org, string $reviewId, string $challengeId, #[\SensitiveParameter] string $token, #[\SensitiveParameter] string $trustedClientIp): ?VerifiedGuestProof
    {
        if (! $this->guestEnabled() || ! self::uuid($reviewId) || ! self::uuid($challengeId) || ! self::hex($token) || ! self::ip($trustedClientIp) || RateLimiter::hit('commerce-guest-proof-ip:'.$org->id.':'.hash('sha256', $trustedClientIp), 900) > 30 || RateLimiter::hit('commerce-guest-proof:'.$org->id.':'.$challengeId.':'.hash('sha256', $trustedClientIp), 900) > 10) {
            return null;
        }
        $observed = $this->row($org->id, $reviewId, $challengeId, false);
        if ($observed === null || ! $this->validToken($observed, $token) || ! $this->currentOffer($org->id, $observed->offer_code, $observed->currency, $observed->snapshot_digest)) {
            return null;
        }

        return DB::transaction(function () use ($org, $reviewId, $challengeId, $token): ?VerifiedGuestProof {
            if (Organization::query()->whereKey($org->id)->lockForUpdate()->first() === null) {
                return null;
            }
            $row = $this->row($org->id, $reviewId, $challengeId, true);
            if ($row === null || ! $this->validToken($row, $token)) {
                return null;
            }
            $secret = bin2hex(random_bytes(32));
            $verified = now();
            if ($row->expires_at->lte($verified)) {
                return null;
            }
            $expiry = $verified->copy()->addMinutes(self::SESSION_TTL_MINUTES);
            $row->forceFill(['verified_at' => $verified, 'token_hash' => null, 'session_hash' => hash('sha256', $secret), 'session_expires_at' => $expiry])->save();
            $this->audit->record($org, null, 'commerce.guest.verified', 'commerce_guest_challenge', $row->id);

            return new VerifiedGuestProof($row->challenge_id, $expiry->toISOString(), $secret);
        });
    }

    /** Local proof-session recheck only, not registration or login. Future account creation needs transactional redemption. */
    public function currentProof(Organization $org, string $reviewId, string $challengeId, #[\SensitiveParameter] string $secret): bool
    {
        if (! $this->guestEnabled() || ! self::uuid($reviewId) || ! self::uuid($challengeId) || ! self::hex($secret)) {
            return false;
        }
        $row = $this->row($org->id, $reviewId, $challengeId, false);

        return $row !== null && $row->sensitive_cleared_at === null && $row->registration_resolved_at === null && $row->superseded_at === null && $row->verified_at !== null && $row->verified_at->lte(now()) && $row->session_expires_at !== null && $row->session_expires_at->gt(now()) && $row->session_hash !== null && hash_equals($row->session_hash, hash('sha256', $secret)) && $this->destination($row) !== null && $this->currentOffer($org->id, $row->offer_code, $row->currency, $row->snapshot_digest);
    }

    /** @return array{CommerceGuestChallenge, string}|null */
    public function lockProof(Organization $org, string $reviewId, string $challengeId, #[\SensitiveParameter] string $secret): ?array
    {
        if (DB::transactionLevel() < 1 || ! $this->currentProof($org, $reviewId, $challengeId, $secret) || Organization::query()->whereKey($org->id)->lockForUpdate()->first() === null) {
            return null;
        }
        $row = $this->row($org->id, $reviewId, $challengeId, true);
        if ($row === null || $row->registration_resolved_at !== null || $row->sensitive_cleared_at !== null || $row->session_hash === null || $row->session_expires_at === null || $row->session_expires_at->lte(now()) || ! hash_equals($row->session_hash, hash('sha256', $secret))) {
            return null;
        }
        $destination = $this->destination($row);

        return $destination === null || ! $this->currentOffer($org->id, $row->offer_code, $row->currency, $row->snapshot_digest) ? null : [$row, $destination];
    }

    public function clearExpiredSensitive(int $limit = 100): int
    {
        $raw = config('workspace.commerce_guest_sensitive_retention_minutes');
        $minutes = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1440]]);
        if ($minutes === false || $limit < 1 || $limit > 1000) {
            return 0;
        }
        $cutoff = now()->subMinutes($minutes);
        $candidates = CommerceGuestChallenge::query()->whereNull('sensitive_cleared_at')
            ->where(function ($query) use ($cutoff): void {
                $query->where('superseded_at', '<=', $cutoff)->orWhere('session_expires_at', '<=', $cutoff)
                    ->orWhere(fn ($query) => $query->whereNull('verified_at')->where('expires_at', '<=', $cutoff));
            })->orderBy('id')->limit($limit)->get(['id', 'organization_id']);
        $count = 0;
        foreach ($candidates as $candidate) {
            $count += DB::transaction(function () use ($candidate, $cutoff): int {
                $org = Organization::query()->whereKey($candidate->organization_id)->lockForUpdate()->first();
                $row = CommerceGuestChallenge::query()->whereKey($candidate->id)->lockForUpdate()->first();
                if ($org === null || $row === null || $row->sensitive_cleared_at !== null || ($row->superseded_at ?? $row->session_expires_at ?? $row->expires_at)->gt($cutoff)) {
                    return 0;
                }
                $row->forceFill(['email_destination' => null, 'token_hash' => null, 'session_hash' => null, 'sensitive_cleared_at' => now()])->save();
                $this->audit->record($org, null, 'commerce.guest.secrets_cleared', 'commerce_guest_challenge', $row->id);

                return 1;
            });
        }

        return $count;
    }

    /** Fresh encrypted-queue delivery recheck. Never infer or reveal existing User status. */
    public function deliverable(int $organizationId, string $challengeId, #[\SensitiveParameter] string $recipient, #[\SensitiveParameter] string $token): bool
    {
        if (config('workspace.commerce_guest_verification') !== true || ! self::uuid($challengeId) || ! self::hex($token)) {
            return false;
        }
        $row = CommerceGuestChallenge::query()->where('organization_id', $organizationId)->where('challenge_id', $challengeId)->first();

        return $row !== null && $this->validToken($row, $token) && $this->destination($row) === Str::lower(trim($recipient)) && $this->currentOffer($organizationId, $row->offer_code, $row->currency, $row->snapshot_digest);
    }

    private function validToken(CommerceGuestChallenge $row, #[\SensitiveParameter] string $token): bool
    {
        return $row->pending() && $row->token_hash !== null && hash_equals($row->token_hash, hash('sha256', $token)) && $this->destination($row) !== null;
    }

    private function destination(CommerceGuestChallenge $row): ?string
    {
        $ciphertext = $row->getRawOriginal('email_destination');
        if (! is_string($ciphertext) || $ciphertext === '') {
            return null;
        }
        try {
            $destination = Crypt::decryptString($ciphertext);
        } catch (DecryptException) {
            return null;
        }
        $fingerprint = VerifiedEmailFingerprint::for($destination);

        return $fingerprint !== null && hash_equals($row->email_fingerprint, $fingerprint) ? $destination : null;
    }

    private function row(int $organizationId, string $reviewId, string $challengeId, bool $lock): ?CommerceGuestChallenge
    {
        $query = CommerceGuestChallenge::query()->where('organization_id', $organizationId)->where('review_id', $reviewId)->where('challenge_id', $challengeId);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    private function currentOffer(int $organizationId, string $publicCode, string $currency, string $digest): bool
    {
        if ($publicCode === '' || strlen($publicCode) > 80 || preg_match('/\A[A-Z]{3}\z/', $currency) !== 1) {
            return false;
        }
        $offer = $this->offers->find($organizationId, $publicCode, $currency, today()->toDateString());

        return $offer !== null && $offer->purchase->organizationId === $organizationId && $offer->purchase->mode === PurchaseMode::Digital && $offer->purchase->currency === $currency && str_replace('_', '-', $offer->purchase->offerCode) === $publicCode && hash_equals($offer->intentFingerprint(), $digest);
    }

    private function guestEnabled(): bool
    {
        return config('workspace.commerce_guest_verification') === true && ! Auth::guard('web')->check();
    }

    private static function uuid(string $id): bool
    {
        return preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $id) === 1;
    }

    private static function hex(string $value): bool
    {
        return preg_match('/\A[0-9a-f]{64}\z/', $value) === 1;
    }

    private static function ip(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_IP) !== false;
    }
}
