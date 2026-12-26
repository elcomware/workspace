<?php

namespace Modules\Portal\Services;

use App\Contracts\Learning\VerifiedTrainingCheckoutConsents;
use App\Contracts\Portal\ClientDocumentCursor;
use App\Contracts\Portal\ClientDocumentEntry;
use App\Contracts\Portal\ClientDocumentKind;
use App\Contracts\Portal\ClientDocumentProjectScope;
use App\Contracts\Portal\ClientDocumentScan;
use App\Contracts\Portal\ScannedClientDocumentSource;
use App\Contracts\Sales\BuyerOrderReads;
use App\Models\User;
use App\Support\PublicCommerce;

/** Accepted purchase metadata is not a receipt or a paid-status assertion. */
final readonly class CommercePurchaseDocumentIndex implements ScannedClientDocumentSource
{
    public function __construct(private CommerceIntents $intents, private BuyerOrderReads $orders, private VerifiedTrainingCheckoutConsents $training) {}

    /** @param list<ClientDocumentProjectScope> $projects */
    public function entries(User $viewer, ?ClientDocumentKind $kind, string $search, ?ClientDocumentCursor $after, int $limit, array $projects = []): array
    {
        return $this->scan($viewer, $kind, $search, $after, $limit, $projects)->entries;
    }

    /** @param list<ClientDocumentProjectScope> $projects */
    public function scan(User $viewer, ?ClientDocumentKind $kind, string $search, ?ClientDocumentCursor $after, int $limit, array $projects = []): ClientDocumentScan
    {
        if ($kind !== null && $kind !== ClientDocumentKind::Purchase) {
            return new ClientDocumentScan([]);
        }
        $seller = PublicCommerce::buyerSeller($viewer);
        if ($seller === null) {
            return new ClientDocumentScan([]);
        }
        $candidates = $this->orders->documentCandidates($seller, $viewer, $search, $after, $limit);
        $ids = array_column($candidates, 'id');
        if ($ids === []) {
            return new ClientDocumentScan([]);
        }
        $verified = $this->orders->indexedForIntents($seller, $viewer, $this->intents->consumedForOrders($seller, $viewer, $ids))
            + $this->orders->indexedForTraining($seller, $viewer, $this->training->consumedForOrders($seller, $viewer, $ids));
        $entries = [];
        foreach ($candidates as $candidate) {
            $order = $verified[$candidate['id']]->summary ?? null;
            if ($order === null) {
                continue;
            }
            $title = str_starts_with(app()->getLocale(), 'fr') ? $order->titleFr : $order->titleEn;
            $entries[] = new ClientDocumentEntry(ClientDocumentKind::Purchase, $candidate['id'], $candidate['date'], $title, $order->reference, 'accepted', null, '/portal/commerce/orders/'.rawurlencode($order->reference).'/payment');
        }
        $last = count($candidates) === $limit ? $candidates[count($candidates) - 1] : null;

        return new ClientDocumentScan($entries, $last === null ? null : new ClientDocumentCursor($last['date'], ClientDocumentKind::Purchase, $last['id']));
    }
}
