<?php

namespace Modules\Finance\Services\Contracts;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Catalogue\PurchaseMode;
use App\Contracts\Catalogue\PurchaseSnapshot;
use App\Contracts\Commerce\HostedCheckoutBrowserDestination;
use App\Contracts\Commerce\HostedCheckoutResolver;
use App\Contracts\Finance\TrainingCheckoutAvailability;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\AutomaticCheckoutPolicy;
use Modules\Finance\Services\AutomaticCheckoutPolicies;
use Modules\Finance\Services\BuyerCheckoutGate;
use Modules\Finance\Services\CheckoutLookupKey;
use Modules\Finance\Services\OrderIncomeScope;

final readonly class FinanceTrainingCheckoutAvailability implements TrainingCheckoutAvailability
{
    public function __construct(private AcceptedOrders $orders, private AutomaticCheckoutPolicies $policies, private HostedCheckoutResolver $providers) {}

    public function ready(PurchaseSnapshot $purchase): bool
    {
        if (DB::transactionLevel() < 1 || ! BuyerCheckoutGate::enabled() || ! BuyerCheckoutGate::confirmationEnabled()
            || config('finance-provider-capture.automatic_finalize') !== true || config('finance-provider-capture.enabled') !== true
            || config('finance-estimates.reviewed_order_invoice_issuance') !== true || config('finance-receivable.enabled') !== true
            || CheckoutLookupKey::configured() === null || $purchase->mode !== PurchaseMode::FixedRequest || $purchase->fulfilment !== FulfilmentKind::Service) {
            return false;
        }
        $org = Organization::query()->whereKey($purchase->organizationId)->lockForUpdate()->first();
        if ($org === null) {
            return false;
        }
        $scope = OrderIncomeScope::trainingPurchaseKey($purchase);
        $policy = AutomaticCheckoutPolicy::query()->where('organization_id', $org->id)->where('legal_entity_id', $purchase->sellerId)
            ->where('scope_key', $scope)->where('status', 'approved')->whereNull('revoked_at')->first();
        $source = $policy === null ? null : $this->orders->find($org->id, $policy->source_order_id);
        if ($policy === null || $source === null || $source->origin !== 'training' || $source->fulfilment !== 'service' || $source->purchasePolicyId !== $purchase->id
            || $source->publicationHash !== $purchase->publicationHash || $source->currency !== $purchase->currency || $source->minorUnits !== $purchase->minorUnits
            || $source->total !== $purchase->total || $source->net !== $purchase->net || $source->taxRate !== $purchase->taxRate || $source->tax !== $purchase->tax || $source->taxPolicy !== $purchase->taxPolicy
            || $this->policies->lockForOrder($org, $source)?->id !== $policy->id) {
            return false;
        }
        $provider = $this->providers->selected();
        $context = $provider->contextForCurrency($purchase->currency);

        return $provider instanceof HostedCheckoutBrowserDestination && $context !== null && $context->mode === 'sandbox' && $context->provider === $policy->provider && $context->merchant === $policy->merchant && $provider->supportsBrowserDestination($context);
    }
}
