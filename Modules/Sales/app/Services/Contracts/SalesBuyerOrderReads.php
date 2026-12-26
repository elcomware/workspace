<?php

namespace Modules\Sales\Services\Contracts;

use App\Contracts\Commerce\BuyerOrderAccess;
use App\Contracts\Commerce\VerifiedEmailFingerprint;
use App\Contracts\Portal\ClientDocumentCursor;
use App\Contracts\Portal\ClientDocumentKind;
use App\Contracts\Portal\ClientDocumentSource;
use App\Contracts\Sales\AcceptedOrders;
use App\Contracts\Sales\BuyerOrderProjection;
use App\Contracts\Sales\BuyerOrderReads;
use App\Contracts\Sales\BuyerOrderSummary;
use App\Models\Organization;
use App\Models\User;
use App\Support\ClientDocumentQuery;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Sales\Models\SalesCommerceBuyer;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesOrderLine;
use Modules\Sales\Services\AcceptedOrderFacts;
use Modules\Sales\Services\DigitalOrderPin;

final class SalesBuyerOrderReads implements BuyerOrderReads
{
    public function __construct(private readonly AcceptedOrders $accepted, private readonly BuyerOrderAccess $buyers) {}

    public function checkoutByReference(Organization $organization, User $buyer, string $reference): ?array
    {
        if (DB::getDriverName() !== 'pgsql' || Auth::guard('web')->id() !== $buyer->id || ! $buyer->hasVerifiedEmail()
            || preg_match('/\A[A-Za-z0-9_-]{1,80}\z/', $reference) !== 1) {
            return null;
        }

        return DB::transaction(function () use ($organization, $buyer, $reference): ?array {
            $order = $this->accepted->findByReference($organization->id, $reference);
            if ($order === null || ! in_array($order->origin, ['digital', 'training'], true) || ($order->origin === 'training' && $order->fulfilment !== 'service')) {
                return null;
            }
            $witness = $this->buyers->lockForCheckout($buyer, $organization->id, $order->orderId);
            if ($witness === null || $witness->origin !== $order->origin || $witness->proofKind !== ($order->origin === 'training' ? 'training_intent' : 'digital_intent')
                || $witness->organizationId !== $order->organizationId || $witness->orderId !== $order->orderId
                || $witness->lineId !== $order->lineId || $witness->accountId !== $order->accountId || $witness->buyerUserId !== $buyer->id) {
                return null;
            }

            return ['orderId' => $order->orderId, 'summary' => new BuyerOrderSummary($order->reference, $order->titleEn, $order->titleFr,
                $order->fulfilment, $order->buyerAcceptedOn, $order->currency, $order->minorUnits, $order->total, str_replace('_', '-', $order->offerCode))];
        });
    }

    public function pageCandidates(Organization $organization, User $buyer, int $page): array
    {
        $fingerprint = VerifiedEmailFingerprint::for($buyer->email);
        if (Auth::guard('web')->id() !== $buyer->id || ! $buyer->hasVerifiedEmail() || $fingerprint === null || $page < 1 || $page > 1000) {
            return ['ids' => [], 'hasMore' => false];
        }
        $account = SalesCommerceBuyer::query()->where('organization_id', $organization->id)->where('user_id', $buyer->id)->first(['id', 'account_id']);
        if ($account === null) {
            return ['ids' => [], 'hasMore' => false];
        }
        $rows = SalesOrder::query()->where('organization_id', $organization->id)->where('account_id', $account->account_id)->where('commerce_buyer_id', $account->id)
            ->whereIn('origin', ['digital', 'training'])->where('status', 'accepted')->where('buyer_email_fingerprint', $fingerprint)
            ->orderByDesc('id')->offset(($page - 1) * 25)->limit(26)->pluck('id');

        return ['ids' => array_values($rows->take(25)->map(fn ($id) => (int) $id)->all()), 'hasMore' => $rows->count() > 25 && $page < 1000];
    }

    public function documentCandidates(Organization $organization, User $buyer, string $search, ?ClientDocumentCursor $after, int $limit): array
    {
        $fingerprint = VerifiedEmailFingerprint::for($buyer->email);
        if (Auth::guard('web')->id() !== $buyer->id || ! $buyer->hasVerifiedEmail() || $fingerprint === null || $limit < 1 || $limit > ClientDocumentSource::MAX_BATCH) {
            return [];
        }
        $account = SalesCommerceBuyer::query()->where('organization_id', $organization->id)->where('user_id', $buyer->id)->first(['id', 'account_id']);
        if ($account === null) {
            return [];
        }
        $query = DB::table('sales_orders as o')->join('sales_order_lines as l', fn ($j) => $j->on('o.organization_id', 'l.organization_id')->on('o.id', 'l.sales_order_id'))
            ->where('o.organization_id', $organization->id)->where('o.account_id', $account->account_id)->where('o.commerce_buyer_id', $account->id)->where('o.buyer_email_fingerprint', $fingerprint)
            ->whereIn('o.origin', ['digital', 'training'])->where('o.status', 'accepted')->whereNotNull('o.buyer_accepted_on')->select('o.id')->selectRaw('DATE(o.buyer_accepted_on) AS date')->distinct();
        ClientDocumentQuery::search($query, $search, ['o.reference', 'l.title_en', 'l.title_fr']);
        $rows = ClientDocumentQuery::order($query, ClientDocumentKind::Purchase, 'DATE(o.buyer_accepted_on)', 'o.id', $after)->limit($limit)->get();

        return array_values($rows->map(fn ($row) => ['id' => (int) $row->id, 'date' => (string) $row->date])->all());
    }

    public function indexedForTraining(Organization $organization, User $buyer, array $consents): array
    {
        $fingerprint = VerifiedEmailFingerprint::for($buyer->email);
        if (Auth::guard('web')->id() !== $buyer->id || ! $buyer->hasVerifiedEmail() || $fingerprint === null || $consents === [] || count($consents) > 25) {
            return [];
        }
        $witnesses = [];
        foreach ($consents as $consent) {
            if ($consent->organizationId === $organization->id && $consent->buyerUserId === $buyer->id && hash_equals($fingerprint, $consent->buyerFingerprint)) {
                $witnesses[$consent->orderId] = $consent;
            }
        }
        if ($witnesses === []) {
            return [];
        }
        $orders = SalesOrder::query()->where('organization_id', $organization->id)->where('origin', 'training')->where('status', 'accepted')
            ->where('buyer_email_fingerprint', $fingerprint)->whereIn('id', array_keys($witnesses))->with(['line', 'commerceBuyer'])->get()->keyBy('id');
        $result = [];
        foreach ($witnesses as $id => $consent) {
            $order = $orders->get($id);
            if (! $order instanceof SalesOrder || ! $order->line instanceof SalesOrderLine || ! $order->commerceBuyer instanceof SalesCommerceBuyer
                || $order->commerceBuyer->organization_id !== $organization->id || $order->commerceBuyer->account_id !== $order->account_id || $order->commerceBuyer->user_id !== $buyer->id
                || $order->request_id !== $consent->intentId || $order->acceptance_reference !== $consent->intentId || ! hash_equals($order->request_hash, $consent->digest)
                || $order->line->fulfilment !== 'service' || $order->line->digital_delivery !== null) {
                continue;
            }
            $snapshot = AcceptedOrderFacts::snapshot($order, $order->line);
            if ($snapshot !== null) {
                $result[$id] = new BuyerOrderProjection($snapshot->lineId, new BuyerOrderSummary($snapshot->reference, $snapshot->titleEn, $snapshot->titleFr,
                    $snapshot->fulfilment, $snapshot->buyerAcceptedOn, $snapshot->currency, $snapshot->minorUnits, $snapshot->total, str_replace('_', '-', $snapshot->offerCode)));
            }
        }

        return $result;
    }

    public function forIntents(Organization $organization, User $buyer, array $intents): array
    {
        return array_values(array_map(static fn (BuyerOrderProjection $record): BuyerOrderSummary => $record->summary, $this->indexedForIntents($organization, $buyer, $intents)));
    }

    public function indexedForIntents(Organization $organization, User $buyer, array $intents): array
    {
        $fingerprint = VerifiedEmailFingerprint::for($buyer->email);
        if (Auth::guard('web')->id() !== $buyer->id || ! $buyer->hasVerifiedEmail() || $fingerprint === null || $intents === [] || count($intents) > 25) {
            return [];
        }
        $witnesses = [];
        foreach ($intents as $intent) {
            if ($intent->organizationId === $organization->id && $intent->buyerUserId === $buyer->id
                && $intent->consumedOrderId !== null && hash_equals($fingerprint, $intent->emailFingerprint)) {
                $witnesses[$intent->consumedOrderId] = $intent;
            }
        }
        if ($witnesses === []) {
            return [];
        }

        // The existing immutable Sales pin and association are revalidated in one bounded batch.
        $orders = SalesOrder::query()->where('organization_id', $organization->id)->where('origin', 'digital')
            ->where('status', 'accepted')->where('buyer_email_fingerprint', $fingerprint)
            ->whereIn('id', array_keys($witnesses))->with(['line', 'commerceBuyer'])->get()->keyBy('id');
        $result = [];
        foreach ($witnesses as $id => $intent) {
            $order = $orders->get($id);
            if (! $order instanceof SalesOrder || ! $order->line instanceof SalesOrderLine || ! $order->commerceBuyer instanceof SalesCommerceBuyer
                || $order->commerceBuyer->organization_id !== $organization->id || $order->commerceBuyer->account_id !== $order->account_id
                || $order->commerceBuyer->user_id !== $buyer->id || $order->request_id !== $intent->intentId
                || ! hash_equals($order->request_hash, $intent->snapshotDigest)) {
                continue;
            }
            $pin = DigitalOrderPin::read($order, $order->line);
            $snapshot = AcceptedOrderFacts::snapshot($order, $order->line);
            if ($pin === null || $snapshot === null || $snapshot->purchasePolicyId !== $intent->purchasePolicyId
                || str_replace('_', '-', $snapshot->offerCode) !== $intent->offerCode || $snapshot->publicationHash !== $intent->publicationHash
                || $snapshot->sellerId !== $intent->sellerId || $snapshot->currency !== $intent->currency
                || $snapshot->minorUnits !== $intent->minorUnits || $snapshot->total !== $intent->total) {
                continue;
            }
            $result[$id] = new BuyerOrderProjection($snapshot->lineId, new BuyerOrderSummary($snapshot->reference, $snapshot->titleEn, $snapshot->titleFr,
                $snapshot->fulfilment, $snapshot->buyerAcceptedOn, $snapshot->currency, $snapshot->minorUnits, $snapshot->total, str_replace('_', '-', $snapshot->offerCode)));
        }

        return $result;
    }
}
