<?php

namespace App\Contracts\Catalogue;

use Illuminate\Container\Attributes\Bind;

#[Bind(NullPreparedDigitalOffers::class)]
interface PreparedDigitalOffers
{
    /** Server-only prepared terms; never an availability, payment or entitlement check. */
    public function find(int $organizationId, string $publicCode, string $currency, string $on): ?PreparedDigitalOffer;

    /** Public discovery candidate only: current approved policy metadata, never storage or delivery eligibility. */
    public function reviewCandidate(int $organizationId, string $publicCode, string $on): bool;

    /** Current prepared policy in its actual approved currency, never proof of checkout availability. */
    public function findCurrent(int $organizationId, string $publicCode, string $on): ?PreparedDigitalOffer;

    /** Inside a caller transaction, lock current offer and seller and re-check current preparation. */
    public function lock(int $organizationId, string $publicCode, string $currency, string $on): ?PreparedDigitalOffer;
}
