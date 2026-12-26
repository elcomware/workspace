<?php

namespace App\Contracts\Sales;

use App\Contracts\Portal\ClientDocumentCursor;
use App\Models\Organization;
use App\Models\User;

final class NullBuyerOrderReads implements BuyerOrderReads
{
    public function checkoutByReference(Organization $organization, User $buyer, string $reference): ?array
    {
        return null;
    }

    public function pageCandidates(Organization $organization, User $buyer, int $page): array
    {
        return ['ids' => [], 'hasMore' => false];
    }

    public function documentCandidates(Organization $organization, User $buyer, string $search, ?ClientDocumentCursor $after, int $limit): array
    {
        return [];
    }

    public function indexedForTraining(Organization $organization, User $buyer, array $consents): array
    {
        return [];
    }

    public function forIntents(Organization $organization, User $buyer, array $intents): array
    {
        return [];
    }

    public function indexedForIntents(Organization $organization, User $buyer, array $intents): array
    {
        return [];
    }
}
