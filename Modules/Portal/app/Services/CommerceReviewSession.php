<?php

namespace Modules\Portal\Services;

use App\Contracts\Catalogue\PreparedDigitalOffer;
use App\Contracts\Commerce\VerifiedEmailFingerprint;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;

/** One short-lived server-side presentation witness per browser session. Never returned as a DTO. */
final class CommerceReviewSession
{
    private const KEY = 'commerce.current_review';

    private const TTL_SECONDS = 900;

    /** @return array{handle:string,intent:string,buyer:int,organization:int,offer:string,currency:string,digest:string,epoch:string,fingerprint:string,expires:int} */
    public function start(Session $session, Organization $organization, User $buyer, PreparedDigitalOffer $offer): array
    {
        $digest = $offer->intentFingerprint();
        $existing = $this->current($session, $organization, $buyer);
        if ($existing !== null && $existing['offer'] === str_replace('_', '-', $offer->purchase->offerCode) && $existing['currency'] === $offer->purchase->currency
            && hash_equals($existing['digest'], $digest)) {
            return $existing;
        }
        $fingerprint = VerifiedEmailFingerprint::for($buyer->email);
        abort_if($buyer->email_verified_at === null || $fingerprint === null, 403);
        $review = [
            'handle' => Str::random(40), 'intent' => (string) Str::uuid(), 'buyer' => $buyer->id, 'organization' => $organization->id,
            'offer' => str_replace('_', '-', $offer->purchase->offerCode), 'currency' => $offer->purchase->currency, 'digest' => $digest,
            'epoch' => $buyer->email_verified_at->toISOString(), 'fingerprint' => $fingerprint, 'expires' => now()->getTimestamp() + self::TTL_SECONDS,
        ];
        $session->put(self::KEY, $review);

        return $review;
    }

    /** @return array{handle:string,intent:string,buyer:int,organization:int,offer:string,currency:string,digest:string,epoch:string,fingerprint:string,expires:int}|null */
    public function current(Session $session, Organization $organization, User $buyer): ?array
    {
        $value = $session->get(self::KEY);
        $fingerprint = VerifiedEmailFingerprint::for($buyer->email);
        if (! is_array($value) || $fingerprint === null || $buyer->email_verified_at === null
            || ($value['buyer'] ?? null) !== $buyer->id || ($value['organization'] ?? null) !== $organization->id
            || ($value['epoch'] ?? null) !== $buyer->email_verified_at->toISOString() || ! is_string($value['fingerprint'] ?? null)
            || ! hash_equals($fingerprint, $value['fingerprint']) || ! is_int($value['expires'] ?? null) || $value['expires'] <= now()->getTimestamp()
            || ! is_string($value['handle'] ?? null) || ! is_string($value['intent'] ?? null) || ! is_string($value['offer'] ?? null)
            || ! is_string($value['currency'] ?? null) || ! is_string($value['digest'] ?? null)) {
            return null;
        }

        return ['handle' => $value['handle'], 'intent' => $value['intent'], 'buyer' => $buyer->id, 'organization' => $organization->id,
            'offer' => $value['offer'], 'currency' => $value['currency'], 'digest' => $value['digest'], 'epoch' => $buyer->email_verified_at->toISOString(),
            'fingerprint' => $fingerprint, 'expires' => $value['expires']];
    }
}
