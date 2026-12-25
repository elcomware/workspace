<?php

namespace Modules\Portal\Http\Controllers;

use App\Contracts\Commerce\BuyerCheckout;
use App\Contracts\Commerce\BuyerCheckoutStatus;
use App\Contracts\Finance\BuyerPaymentReceipt;
use App\Contracts\Learning\TrainingCheckoutPortal;
use App\Contracts\Portal\ClientLanding;
use App\Contracts\Sales\BuyerOrderReads;
use App\Contracts\Sales\BuyerOrderSummary;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\PublicCommerce;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Modules\Portal\Services\CommerceIntents;
use Symfony\Component\HttpFoundation\Response;

final class CommercePaymentController
{
    private const RETURN_KEY = 'commerce.payment_return';

    public function __construct(private readonly CommerceIntents $intents, private readonly BuyerOrderReads $orders, private readonly BuyerCheckout $checkout) {}

    public function show(Request $request, string $reference, ClientLanding $landing, TrainingCheckoutPortal $training): Response
    {
        $page = self::page($request);
        $clean = self::query($page);
        if ($request->query() !== $clean) {
            return self::private(redirect()->route('portal.commerce.payment.show', ['reference' => $reference, ...$clean]));
        }
        $selected = $this->selected($request, $reference, $page);
        abort_if($selected === null, 404);
        [$seller, $buyer, $orderId, $summary] = $selected;
        $status = $this->checkout->read($seller, $buyer, $orderId) ?? new BuyerCheckoutStatus('unavailable');
        $parameters = ['reference' => $reference, ...$clean];

        return self::private(Inertia::render('portal/commerce-payment', [
            'order' => $summary,
            'payment' => ['state' => $status->state, 'verifiedReceived' => $status->verifiedReceived, 'remaining' => $status->remaining,
                'startUrl' => $status->canStart ? route('portal.commerce.payment.start', $parameters, false) : null,
                'redirectUrl' => $status->canRedirect ? route('portal.commerce.payment.continue', $parameters, false) : null,
                'refreshUrl' => $status->canRefresh ? route('portal.commerce.payment.refresh', $parameters, false) : null],
            'ordersUrl' => route('portal.commerce.orders', $clean, false),
            'training' => $summary->fulfilment === 'service' ? $training->details($seller, $buyer, $orderId) : null,
            'receiptUrl' => $status->state === 'verified_paid' ? route('portal.commerce.payment.receipt', $parameters, false) : null,
            'projects' => $landing->projects($buyer->id),
        ])->toResponse($request));
    }

    public function receipt(Request $request, string $reference, BuyerPaymentReceipt $receipts): Response
    {
        $selected = $this->selected($request, $reference, self::page($request));
        abort_if($selected === null, 404);
        [$seller, $buyer, $orderId] = $selected;
        $receipt = $receipts->read($seller, $buyer, $orderId);
        abort_if($receipt === null, 404);

        return self::private(Inertia::render('portal/commerce-receipt', ['receipt' => $receipt,
            'backUrl' => route('portal.commerce.payment.show', ['reference' => $reference, ...self::query(self::page($request))], false)])->toResponse($request));
    }

    public function start(Request $request, string $reference): Response
    {
        $page = self::page($request);
        $selected = $this->selected($request, $reference, $page);
        abort_if($selected === null, 404);
        [$seller,$buyer,$id] = $selected;
        $status = $this->checkout->start($seller, $buyer, $id);
        abort_if($status === null, 404);

        return self::private(redirect()->route('portal.commerce.payment.show', ['reference' => $reference, ...self::query($page)], 303));
    }

    public function continue(Request $request, string $reference): Response
    {
        $page = self::page($request);
        $selected = $this->selected($request, $reference, $page);
        abort_if($selected === null, 404);
        [$seller,$buyer,$id] = $selected;
        $destination = $this->checkout->redirect($seller, $buyer, $id);
        abort_if($destination === null, 404);
        // A local navigation hint only; no provider token, URL or payment state is stored.
        $request->session()->put(self::RETURN_KEY, ['buyer' => $buyer->id, 'reference' => $reference, 'page' => $page, 'at' => now()->timestamp]);

        return self::private(Inertia::location($destination->url()));
    }

    public function refresh(Request $request, string $reference): Response
    {
        $page = self::page($request);
        $selected = $this->selected($request, $reference, $page);
        abort_if($selected === null, 404);
        [$seller,$buyer,$id] = $selected;
        abort_unless($this->checkout->refresh($seller, $buyer, $id), 404);

        return self::private(redirect()->route('portal.commerce.payment.show', ['reference' => $reference, ...self::query($page)], 303));
    }

    /** Browser navigation is not provider confirmation. Discard all query values, even before authentication. */
    public function returning(Request $request): Response
    {
        $hint = $request->session()->pull(self::RETURN_KEY);
        $buyer = $request->user();
        if (is_array($hint) && $buyer instanceof User && ($hint['buyer'] ?? null) === $buyer->id && is_string($hint['reference'] ?? null)
            && is_int($hint['at'] ?? null) && $hint['at'] <= now()->timestamp && $hint['at'] >= now()->subDay()->timestamp && is_int($hint['page'] ?? null)
            && $this->selected($request, $hint['reference'], $hint['page']) !== null) {
            return self::private(redirect()->route('portal.commerce.payment.show', ['reference' => $hint['reference'], ...self::query($hint['page'])]));
        }

        return self::private(redirect()->route('portal.commerce.orders'));
    }

    /** @return array{Organization,User,int,BuyerOrderSummary}|null */
    private function selected(Request $request, string $reference, int $page): ?array
    {
        $seller = PublicCommerce::seller();
        $buyer = $request->user();
        if ($seller === null || ! $buyer instanceof User || ! $buyer->hasVerifiedEmail() || $page < 1 || $page > 1000 || Membership::query()
            ->where('organization_id', $seller->id)->where('user_id', $buyer->id)->exists()) {
            return null;
        }
        $selected = $this->orders->checkoutByReference($seller, $buyer, $reference);
        if ($selected !== null) {
            return [$seller, $buyer, $selected['orderId'], $selected['summary']];
        }
        // The non-PostgreSQL review environment can still display legacy verified
        // digital order metadata; all actual checkout authority remains unavailable there.
        if (DB::getDriverName() !== 'pgsql') {
            $verified = $this->intents->consumedForBuyer($seller, $buyer, $page);
            foreach ($this->orders->indexedForIntents($seller, $buyer, $verified['intents']) as $id => $projection) {
                if (hash_equals($projection->summary->reference, $reference)) {
                    return [$seller, $buyer, $id, $projection->summary];
                }
            }
        }

        return null;
    }

    private static function page(Request $request): int
    {
        return max(1, min(1000, $request->integer('page', 1)));
    }

    /** @return array<string,string> */
    private static function query(int $page): array
    {
        return $page === 1 ? [] : ['page' => (string) $page];
    }

    private static function private(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
