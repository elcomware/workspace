<?php

namespace Modules\Sales\Actions;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\AuditTrail;
use App\Contracts\Catalogue\PurchasableOffers;
use App\Contracts\Catalogue\PurchaseMode;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Sales\Models\Account;
use Modules\Sales\Models\SalesOrder;
use Modules\Sales\Models\SalesOrderLine;

final class RequestOrder
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly AuditTrail $audit,
        private readonly PurchasableOffers $offers,
        private readonly ReferenceNumbers $numbers,
    ) {}

    public function handle(Organization $organization, Membership $actor, int $accountId, string $offerCode, string $currency, int $policyId, string $requestId): SalesOrder
    {
        if (! Str::isUuid($requestId, 4)) {
            throw ValidationException::withMessages(['request_id' => __('Refresh the order form and try again.')]);
        }
        $requestId = strtolower($requestId);
        $hash = hash('sha256', serialize([$accountId, $offerCode, $currency, $policyId]));

        return DB::transaction(function () use ($organization, $actor, $accountId, $offerCode, $currency, $policyId, $requestId, $hash): SalesOrder {
            $actor = $this->access->lockGlobalPermission($organization, $actor, 'sales.manage');
            // Serialize a request identifier even when its conflicting submission changes account.
            Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail(['id']);
            $existing = SalesOrder::query()->where('organization_id', $organization->id)->where('request_id', $requestId)->first();
            if ($existing !== null) {
                if (! hash_equals($existing->request_hash, $hash)) {
                    throw ValidationException::withMessages(['request_id' => __('This order request has changed. Start a new request.')]);
                }

                return $existing;
            }
            $account = Account::query()->where('organization_id', $organization->id)->lockForUpdate()->findOrFail($accountId);
            if ($account->status !== 'active') {
                throw ValidationException::withMessages(['account_id' => __('Choose an active client account.')]);
            }
            $on = now()->toDateString();
            $snapshot = $this->offers->lock($organization->id, $offerCode, $currency, $on);
            if ($snapshot === null || $snapshot->id !== $policyId || $snapshot->mode !== PurchaseMode::FixedRequest) {
                throw ValidationException::withMessages(['offer_code' => __('The offer has changed or is not available. Choose the current offer.')]);
            }
            $order = SalesOrder::query()->create([
                'organization_id' => $organization->id, 'account_id' => $accountId, 'seller_id' => $snapshot->sellerId,
                'reference' => $this->numbers->next($organization->id, 'sales_order', $on),
                'request_id' => $requestId, 'request_hash' => $hash, 'currency' => $snapshot->currency, 'minor_units' => $snapshot->minorUnits,
                'net' => $snapshot->net, 'tax' => $snapshot->tax, 'total' => $snapshot->total, 'status' => 'requested', 'revision' => 1, 'requested_by' => $actor->id,
            ]);
            SalesOrderLine::query()->create([
                'organization_id' => $organization->id, 'sales_order_id' => $order->id, 'offer_id' => $snapshot->offerId,
                'purchase_policy_id' => $snapshot->id, 'offer_code' => $snapshot->offerCode, 'publication_hash' => $snapshot->publicationHash,
                'fulfilment' => $snapshot->fulfilment->value, 'title_en' => $snapshot->titleEn, 'title_fr' => $snapshot->titleFr,
                'scope_en' => $snapshot->scopeEn, 'scope_fr' => $snapshot->scopeFr, 'terms_version' => $snapshot->termsVersion,
                'terms_en' => $snapshot->termsEn, 'terms_fr' => $snapshot->termsFr, 'effective_from' => $snapshot->effectiveFrom, 'effective_to' => $snapshot->effectiveTo,
                'tax_policy' => $snapshot->taxPolicy, 'net' => $snapshot->net, 'tax_rate' => $snapshot->taxRate, 'tax' => $snapshot->tax, 'total' => $snapshot->total,
            ]);
            $this->audit->record($organization, $actor, 'sales.order.requested', 'sales_order', $order->id, ['policy_id' => $snapshot->id]);

            return $order;
        });
    }
}
