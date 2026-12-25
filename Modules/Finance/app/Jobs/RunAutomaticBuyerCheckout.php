<?php

namespace Modules\Finance\Jobs;

use App\Contracts\Sales\AcceptedOrders;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Models\AutomaticBuyerCheckoutRequest;
use Modules\Finance\Services\AutomaticBuyerCheckoutPreparation;
use Modules\Finance\Services\BuyerCheckoutEligibility;
use Modules\Finance\Services\BuyerCheckoutGate;
use Modules\Finance\Services\Contracts\FinanceBuyerCheckout;
use Throwable;

/** Prepare exact reviewed Finance records, then enqueue the existing hosted checkout worker. */
final class RunAutomaticBuyerCheckout implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $requestId, public readonly int $generation) {}

    public function handle(AutomaticBuyerCheckoutPreparation $preparation, FinanceBuyerCheckout $checkout, AcceptedOrders $orders, BuyerCheckoutEligibility $eligibility): void
    {
        if (DB::transactionLevel() !== 0 || ! BuyerCheckoutGate::enabled()) {
            return;
        }
        $request = AutomaticBuyerCheckoutRequest::query()->whereKey($this->requestId)->where('generation', $this->generation)->where('state', 'queued')->first();
        if ($request === null || $request->buyer_user_id === null) {
            return;
        }
        $org = Organization::query()->whereKey($request->organization_id)->first();
        $buyer = User::query()->whereKey($request->buyer_user_id)->first();
        if ($org === null || $buyer === null) {
            return;
        }
        try {
            $order = $orders->find($org->id, $request->order_id);
            if ($order !== null && $eligibility->browserAvailable($order->currency)) {
                $reservation = $preparation->prepare($org, $buyer, $request->order_id);
                if ($reservation !== null && $checkout->handoffAutomatic($org, $buyer, $request, $reservation->id)) {
                    return;
                }
            }
        } catch (Throwable) { /* Never log a private payment or provider response. */
        }
        AutomaticBuyerCheckoutRequest::query()->whereKey($request->id)->where('generation', $this->generation)->where('state', 'queued')->update(['state' => 'retry']);
    }
}
