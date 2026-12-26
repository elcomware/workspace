<?php

namespace App\Contracts\Sales;

use App\Contracts\Commerce\VerifiedCommerceIntent;
use App\Contracts\Learning\ConsumedTrainingCheckoutConsent;
use App\Contracts\Portal\ClientDocumentCursor;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;

#[Bind(NullBuyerOrderReads::class)]
interface BuyerOrderReads
{
    /** @return array{orderId:int,summary:BuyerOrderSummary}|null */
    public function checkoutByReference(Organization $organization, User $buyer, string $reference): ?array;

    /** Bounded current buyer order candidate IDs, never returned directly to the browser.
     * @return array{ids:list<int>,hasMore:bool}
     */
    public function pageCandidates(Organization $organization, User $buyer, int $page): array;

    /** @return list<array{id:int,date:string}> Bounded candidates only; must revalidate consumed identity and immutable orders. */
    public function documentCandidates(Organization $organization, User $buyer, string $search, ?ClientDocumentCursor $after, int $limit): array;

    /** @param list<ConsumedTrainingCheckoutConsent> $consents
     * @return array<int,BuyerOrderProjection>
     */
    public function indexedForTraining(Organization $organization, User $buyer, array $consents): array;

    /**
     * Present at most 25 accepted orders for the current buyer using fresh, consumed Portal identity witnesses.
     * No raw commercial pin, identity fingerprint, or provider reference is returned.
     *
     * @param  list<VerifiedCommerceIntent>  $intents
     * @return list<BuyerOrderSummary>
     */
    public function forIntents(Organization $organization, User $buyer, array $intents): array;

    /**
     * Same bounded verification, keyed by internal order id for private grant metadata projection.
     *
     * @param  list<VerifiedCommerceIntent>  $intents
     * @return array<int,BuyerOrderProjection>
     */
    public function indexedForIntents(Organization $organization, User $buyer, array $intents): array;
}
