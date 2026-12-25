<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AuditTrail;
use App\Contracts\Commerce\CheckoutIdentity;
use App\Contracts\Commerce\CheckoutRequest;
use App\Contracts\Commerce\CheckoutSession;
use App\Models\Organization;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\EncryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Encryption\MissingAppKeyException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;
use Modules\Finance\Models\HostedCheckoutDispatchClaim;
use Modules\Finance\Models\HostedCheckoutDispatchPreflight;
use Modules\Finance\Models\HostedCheckoutReservation;
use Modules\Finance\Models\HostedCheckoutSession;

/** Internal-only protected session storage. No route, dispatch claim, provider I/O or payment authority. */
final class HostedCheckoutSessionVault
{
    public function __construct(private readonly AuditTrail $audit) {}

    /** Caller-owned transaction: establish/verify the stable witness before any durable dispatch claim. */
    public function prepareLookupWitness(): bool
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Checkout key preflight requires an open caller transaction.');
        }
        $key = CheckoutLookupKey::configured();

        return DB::getDriverName() === 'pgsql' && $key !== null && $this->keyMatches($key, true);
    }

    public function attach(int $organizationId, int $reservationId, #[\SensitiveParameter] CheckoutSession $created): ?HostedCheckoutSessionLocator
    {
        if (DB::getDriverName() !== 'pgsql') {
            return null;
        }

        return DB::transaction(function () use ($organizationId, $reservationId, $created): ?HostedCheckoutSessionLocator {
            $org = Organization::query()->whereKey($organizationId)->lockForUpdate()->first();
            $reservation = $org === null ? null : $this->lockedReservation($organizationId, $reservationId);
            if ($org === null || $reservation === null || ! in_array($reservation->state, ['dispatching', 'session_ready'], true)) {
                return null;
            }
            if (! self::hasClaim($reservation)) {
                $this->hold($org, $reservation);

                return null;
            }
            $key = CheckoutLookupKey::configured();
            if ($key === null) {
                $this->holdDispatch($org, $reservation);

                return null;
            }
            $digest = $key->digest($created->identity);
            $urlBinding = $key->urlBinding($created->identity, $created->url);
            if ($digest === null || $urlBinding === null || ! self::pinned($reservation, $created->identity) || ! self::validUrl($created->url)) {
                $this->hold($org, $reservation);

                return null;
            }
            if (! $this->keyMatches($key, false)) {
                // A config-only key change does not destroy prior valid sessions. New uncertain dispatches stay held.
                $this->holdDispatch($org, $reservation);

                return null;
            }
            $existing = HostedCheckoutSession::query()->where('organization_id', $organizationId)->where('reservation_id', $reservationId)->lockForUpdate()->first();
            if ($reservation->state === 'session_ready') {
                if ($existing !== null && $this->sameSession($existing, $digest, $urlBinding, $created)) {
                    return self::locator($existing);
                }
                $this->hold($org, $reservation);

                return null;
            }
            if ($existing !== null || HostedCheckoutSession::query()->where('lookup_hmac', $digest)->exists()) {
                $this->hold($org, $reservation);

                return null;
            }
            try {
                // Savepoint preserves the outer hold transaction if another tenant wins the global identity uniqueness race.
                $saved = DB::transaction(fn () => HostedCheckoutSession::create([
                    'organization_id' => $organizationId, 'reservation_id' => $reservationId, 'lookup_hmac' => $digest,
                    'external_reference' => $created->identity->externalReference, 'hosted_url' => $created->url, 'hosted_url_binding' => $urlBinding, 'recorded_at' => now(),
                ]));
            } catch (UniqueConstraintViolationException|EncryptException|MissingAppKeyException) {
                $this->hold($org, $reservation);

                return null;
            }
            $reservation->forceFill(['state' => 'session_ready'])->save();
            $this->audit->record($org, null, 'finance.checkout.session_recorded', 'hosted_checkout_reservation', $reservationId, ['session_id' => $saved->id]);

            return self::locator($saved);
        });
    }

    /** The lookup is read-only: it never creates a key witness, a slot or a hold. */
    public function locate(#[\SensitiveParameter] CheckoutIdentity $identity): ?HostedCheckoutSessionLocator
    {
        $key = CheckoutLookupKey::configured();
        if (DB::getDriverName() !== 'pgsql' || $key === null || ! $this->keyMatches($key, false)) {
            return null;
        }
        $digest = $key->digest($identity);
        if ($digest === null) {
            return null;
        }
        // Never read the hosted URL for routing a possible notification.
        $session = HostedCheckoutSession::query()->where('lookup_hmac', $digest)->first(['id', 'organization_id', 'reservation_id', 'external_reference']);
        if ($session === null) {
            return null;
        }
        $reservation = HostedCheckoutReservation::query()->where('organization_id', $session->organization_id)->whereKey($session->reservation_id)->first();
        if ($reservation === null || $reservation->state !== 'session_ready' || ! self::pinned($reservation, $identity) || ! self::hasClaim($reservation)) {
            return null;
        }
        try {
            return hash_equals($session->external_reference, $identity->externalReference) ? self::locator($session) : null;
        } catch (DecryptException|MissingAppKeyException) {
            return null;
        }
    }

    /** Internal pinned confirmation identity, never a public lookup or hosted URL. Current buyer changes do not erase funds evidence. */
    public function confirmationAttempt(int $organizationId, int $reservationId): ?CheckoutConfirmationAttempt
    {
        $key = CheckoutLookupKey::configured();
        if (DB::getDriverName() !== 'pgsql' || $key === null || ! $this->keyMatches($key, false)) {
            return null;
        }
        $reservation = HostedCheckoutReservation::query()->where('organization_id', $organizationId)->whereKey($reservationId)->first();
        if ($reservation === null || ! in_array($reservation->state, ['session_ready', 'uncertain'], true)) {
            return null;
        }
        $claim = HostedCheckoutDispatchClaim::query()->where('organization_id', $organizationId)->where('reservation_id', $reservationId)->where('order_line_id', $reservation->order_line_id)->first();
        $preflight = $claim === null ? null : HostedCheckoutDispatchPreflight::query()->where('organization_id', $organizationId)->where('claim_id', $claim->id)->first();
        $session = HostedCheckoutSession::query()->where('organization_id', $organizationId)->where('reservation_id', $reservationId)->first(['id', 'organization_id', 'reservation_id', 'lookup_hmac', 'external_reference', 'recorded_at']);
        if ($claim === null || $preflight === null || $session === null || $preflight->checked_at->gt($claim->claimed_at) || $claim->claimed_at->isFuture()
            || $session->recorded_at->lt($claim->claimed_at) || $session->recorded_at->isFuture()) {
            return null;
        }
        try {
            $identity = new CheckoutIdentity($reservation->provider, $reservation->merchant, $reservation->mode, $session->external_reference);
            $digest = $key->digest($identity);
            $request = new CheckoutRequest($reservation->reference, $reservation->amount_minor, $reservation->currency);
            if ($digest === null || ! hash_equals($session->lookup_hmac, $digest)) {
                return null;
            }
        } catch (DecryptException|MissingAppKeyException|InvalidArgumentException) {
            return null;
        }

        return new CheckoutConfirmationAttempt($organizationId, $reservationId, $claim->id, $preflight->id, $session->id,
            $reservation->order_id, $reservation->order_line_id, $reservation->invoice_id, $reservation->seller_id, $reservation->account_id,
            $reservation->minor_units, $claim->claimed_at->copy()->utc()->format('Y-m-d\TH:i:sP'), $identity, $request, $digest);
    }

    /** A dispatcher may later use this to hold a transport ambiguity; cannot claim a new dispatch. */
    public function markUncertain(int $organizationId, int $reservationId): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return false;
        }

        return DB::transaction(function () use ($organizationId, $reservationId): bool {
            $org = Organization::query()->whereKey($organizationId)->lockForUpdate()->first();
            $reservation = $org === null ? null : $this->lockedReservation($organizationId, $reservationId);
            if ($org === null || $reservation === null || ! in_array($reservation->state, ['dispatching', 'uncertain'], true)) {
                return false;
            }
            $this->holdDispatch($org, $reservation);

            return true;
        });
    }

    private function lockedReservation(int $organizationId, int $reservationId): ?HostedCheckoutReservation
    {
        return HostedCheckoutReservation::query()->where('organization_id', $organizationId)->whereKey($reservationId)->lockForUpdate()->first();
    }

    private function keyMatches(CheckoutLookupKey $key, bool $initialize): bool
    {
        $fingerprint = DB::table('hosted_checkout_key_witness')->where('id', 1)->value('fingerprint');
        if ($fingerprint === null && $initialize) {
            // Lost witness with any durable claim or identity is corruption, never implicit key rotation.
            if (HostedCheckoutSession::query()->exists() || HostedCheckoutDispatchClaim::query()->exists()) {
                return false;
            }
            // Concurrent first attaches cannot establish different keys: the singleton PK serializes this insert.
            DB::table('hosted_checkout_key_witness')->insertOrIgnore(['id' => 1, 'fingerprint' => $key->witness(), 'created_at' => now()]);
            $fingerprint = DB::table('hosted_checkout_key_witness')->where('id', 1)->value('fingerprint');
        }

        return is_string($fingerprint) && hash_equals($fingerprint, $key->witness());
    }

    private static function hasClaim(HostedCheckoutReservation $reservation): bool
    {
        return HostedCheckoutDispatchClaim::query()->where('organization_id', $reservation->organization_id)->where('reservation_id', $reservation->id)
            ->where('order_line_id', $reservation->order_line_id)->exists();
    }

    private static function pinned(HostedCheckoutReservation $reservation, #[\SensitiveParameter] CheckoutIdentity $identity): bool
    {
        return $reservation->provider === $identity->provider && $reservation->merchant === $identity->merchant && $reservation->mode === $identity->mode;
    }

    private static function validUrl(#[\SensitiveParameter] string $url): bool
    {
        if ($url === '' || strlen($url) > 4096 || str_contains($url, '\\') || preg_match('/[\x00-\x20\x7f]/', $url) === 1 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $parts = parse_url($url);

        return $parts !== false && ($parts['scheme'] ?? '') === 'https' && isset($parts['host']) && $parts['host'] !== ''
            && ! array_key_exists('user', $parts) && ! array_key_exists('pass', $parts) && ! array_key_exists('fragment', $parts);
    }

    private function sameSession(HostedCheckoutSession $existing, string $digest, string $urlBinding, #[\SensitiveParameter] CheckoutSession $created): bool
    {
        try {
            return ($existing->hosted_url_binding === null || hash_equals($existing->hosted_url_binding, $urlBinding)) && hash_equals($existing->lookup_hmac, $digest) && hash_equals($existing->external_reference, $created->identity->externalReference)
                && hash_equals($existing->hosted_url, $created->url);
        } catch (DecryptException|MissingAppKeyException) {
            return false;
        }
    }

    private function holdDispatch(Organization $org, HostedCheckoutReservation $reservation): void
    {
        if ($reservation->state === 'dispatching') {
            $this->hold($org, $reservation);
        }
    }

    private function hold(Organization $org, HostedCheckoutReservation $reservation): void
    {
        $reservation->forceFill(['state' => 'uncertain'])->save();
        $this->audit->record($org, null, 'finance.checkout.held', 'hosted_checkout_reservation', $reservation->id);
    }

    private static function locator(HostedCheckoutSession $session): HostedCheckoutSessionLocator
    {
        return new HostedCheckoutSessionLocator($session->organization_id, $session->reservation_id, $session->id);
    }
}
