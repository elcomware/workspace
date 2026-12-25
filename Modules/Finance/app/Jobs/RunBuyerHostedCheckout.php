<?php

namespace Modules\Finance\Jobs;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Sales\AcceptedOrders;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Modules\Finance\Actions\DispatchHostedCheckout;
use Modules\Finance\Actions\PrepareHostedCheckoutRelease;
use Modules\Finance\Models\HostedCheckoutBuyerRequest;
use Modules\Finance\Models\HostedCheckoutReservation;
use Modules\Finance\Services\BuyerCheckoutGate;
use Modules\Finance\Services\CheckoutReadinessState;
use Modules\Finance\Services\OrderIncomeScope;
use Throwable;

/** Queue opaque local request ID/generation only. */
final class RunBuyerHostedCheckout implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public bool $failOnTimeout = true;

    public function __construct(public readonly int $requestId, public readonly int $generation) {}

    public function handle(AcceptedOrders $orders, PrepareHostedCheckoutRelease $prepare, DispatchHostedCheckout $dispatch): void
    {
        if (DB::transactionLevel() !== 0 || ! BuyerCheckoutGate::enabled()) {
            return;
        }
        $request = HostedCheckoutBuyerRequest::query()->whereKey($this->requestId)->where('generation', $this->generation)->where('state', 'queued')->first();
        if ($request === null || $request->buyer_user_id === null) {
            return;
        }
        $r = HostedCheckoutReservation::query()->where('organization_id', $request->organization_id)->whereKey($request->reservation_id)->first();
        $org = Organization::query()->whereKey($request->organization_id)->first();
        $buyer = User::query()->whereKey($request->buyer_user_id)->first();
        if ($r === null || $org === null || $buyer === null || $r->state !== 'reserved') {
            return;
        }
        try {
            $order = $orders->find($org->id, $r->order_id);
            $kind = $order === null ? null : FulfilmentKind::tryFrom($order->fulfilment);
            if ($order !== null && OrderIncomeScope::supportsAutomatic($order) && $kind !== null) {
                $ready = $order->origin === 'training' || ! in_array($kind, [FulfilmentKind::Software, FulfilmentKind::Template], true) || $prepare->handle($org, $buyer, $r->order_id) === CheckoutReadinessState::Ready;
                if ($ready && BuyerCheckoutGate::enabled() && HostedCheckoutBuyerRequest::query()->whereKey($request->id)->where('generation', $this->generation)->where('state', 'queued')->exists()) {
                    $dispatch->handle($org, $buyer, $r->order_id);
                }
            }
        } catch (Throwable) { /* Never log a provider response, token, private path or URL. */
        }
        $current = HostedCheckoutReservation::query()->where('organization_id', $request->organization_id)->whereKey($request->reservation_id)->first();
        HostedCheckoutBuyerRequest::query()->whereKey($request->id)->where('generation', $this->generation)->where('state', 'queued')->update(['state' => $current?->state === 'reserved' ? 'retry' : 'finished']);
    }
}
