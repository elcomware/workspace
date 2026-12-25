<?php

namespace Modules\Portal\Http\Controllers;

use App\Contracts\Access\LegalEntities;
use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Portal\ClientLanding;
use App\Contracts\Publishing\PublishedOffers;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\PublicCatalogue;
use App\Support\PublicCommerce;
use App\Support\PublicOfferRoute;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Portal\Services\CommerceBuyerOrders;
use Modules\Portal\Services\CommerceIntents;
use Modules\Portal\Services\CommerceReviewSession;
use Symfony\Component\HttpFoundation\Response;

final class CommerceCheckoutController
{
    public function __construct(private readonly PreparedDigitalOffers $offers, private readonly CommerceIntents $intents,
        private readonly DigitalOrderAcceptance $acceptance, private readonly CommerceReviewSession $review, private readonly CommerceBuyerOrders $orders) {}

    public function show(Request $request, string $offer): Response
    {
        abort_unless(PublicCommerce::enabled() && PublicOfferRoute::validId($offer), 404);
        [$seller, $buyer] = $this->buyer($request);
        $prepared = $this->offers->findCurrent($seller->id, $offer, today()->toDateString());
        abort_if($prepared === null || $prepared->accessWindow === null || ! $prepared->accessWindow->validFor($prepared->purchase->fulfilment, $prepared->durationDays) || str_replace('_', '-', $prepared->purchase->offerCode) !== $offer, 404);
        $purchase = $prepared->purchase;
        $entity = app(LegalEntities::class)->find($seller->id, $purchase->sellerId);
        abort_if($entity === null, 404);
        $witness = $this->review->start($request->session(), $seller, $buyer, $prepared);
        $language = str_starts_with(app()->currentLocale(), 'fr') ? 'fr' : 'en';
        $entry = PublicOfferRoute::find(app(PublishedOffers::class)->entries($seller->id), $offer);
        $cover = $entry === null ? null : PublicCatalogue::present($entry, $language);
        $response = Inertia::render('portal/commerce-review', [
            'reviewHandle' => $witness['handle'],
            'buyer' => ['name' => $buyer->name, 'email' => $buyer->email],
            'product' => ['titleEn' => $purchase->titleEn, 'titleFr' => $purchase->titleFr, 'scopeEn' => $purchase->scopeEn, 'scopeFr' => $purchase->scopeFr,
                'termsEn' => $purchase->termsEn, 'termsFr' => $purchase->termsFr, 'termsVersion' => $purchase->termsVersion,
                'fulfilment' => $purchase->fulfilment->value, 'seller' => $entity->name, 'currency' => $purchase->currency,
                'minorUnits' => $purchase->minorUnits, 'net' => $purchase->net, 'tax' => $purchase->tax, 'total' => $purchase->total,
                'durationDays' => $prepared->durationDays, 'accessWindow' => ['durationDays' => $prepared->accessWindow->durationDays, 'nonExpiring' => $prepared->accessWindow->nonExpiring, 'startBasis' => $prepared->accessWindow->startBasis], 'outputFormat' => $prepared->outputFormat, 'generationQuota' => $prepared->generationQuota,
                'image' => $cover['image'] ?? null, 'icon' => $cover['icon'] ?? 'briefcase'],
            'offerUrl' => '/'.$language.'/offers/'.$offer.'/',
            'acceptUrl' => route('portal.commerce.accept', [], false),
            'ordersUrl' => route('portal.commerce.orders', [], false),
        ])->toResponse($request);

        return self::private($response);
    }

    public function accept(Request $request): JsonResponse
    {
        abort_unless(PublicCommerce::enabled(), 404);
        [$seller, $buyer] = $this->buyer($request);
        $witness = $this->review->current($request->session(), $seller, $buyer);
        $handle = $request->input('review');
        if ($witness === null || ! is_string($handle) || ! hash_equals($witness['handle'], $handle) || $request->input('accepted') !== true) {
            return $this->unavailable();
        }
        try {
            $this->intents->accept($seller, $buyer, $witness['intent'], $witness['offer'], $witness['currency'], $witness['digest'], true);
            $order = $this->acceptance->accept($seller, $buyer, $witness['intent']);
        } catch (ValidationException) {
            return $this->unavailable();
        }
        if ($order === null || $order->buyerUserId !== $buyer->id || $order->order->organizationId !== $seller->id) {
            return $this->unavailable();
        }

        return response()->json(['next' => route('portal.commerce.orders', ['accepted' => $order->order->reference], false)], 200, ['Cache-Control' => 'private, no-store']);
    }

    public function orders(Request $request, ClientLanding $landing): Response
    {
        [$seller, $buyer] = $this->buyer($request);
        $page = max(1, min(1000, $request->integer('page', 1)));
        $result = $this->orders->page($seller, $buyer, $page);
        $selected = $request->input('accepted');
        $confirmed = null;
        if (is_string($selected)) {
            foreach ($result['orders'] as $order) {
                if ($order->reference === $selected) {
                    $confirmed = $order->reference;
                    break;
                }
            }
        }
        $language = str_starts_with(app()->currentLocale(), 'fr') ? 'fr' : 'en';
        $response = Inertia::render('portal/commerce-orders', [
            'orders' => $result['orders'], 'page' => $page, 'hasMore' => $result['hasMore'], 'acceptedReference' => $confirmed,
            'catalogueUrl' => '/'.$language.'/products/',
            'projects' => $landing->projects($buyer->id),
        ])->toResponse($request);

        return self::private($response);
    }

    /** @return array{Organization,User} */
    private function buyer(Request $request): array
    {
        $seller = PublicCommerce::seller();
        $buyer = $request->user();
        abort_if($seller === null || ! $buyer instanceof User || ! $buyer->hasVerifiedEmail() || Membership::query()
            ->where('organization_id', $seller->id)->where('user_id', $buyer->id)->exists(), 404);

        return [$seller, $buyer];
    }

    private function unavailable(): JsonResponse
    {
        return response()->json(['message' => __('commerce-intent.unavailable')], 422, ['Cache-Control' => 'private, no-store']);
    }

    private static function private(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
