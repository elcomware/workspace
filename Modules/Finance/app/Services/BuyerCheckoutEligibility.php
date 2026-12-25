<?php

namespace Modules\Finance\Services;

use App\Contracts\Catalogue\FulfilmentKind;
use App\Contracts\Commerce\BuyerCheckoutDestination;
use App\Contracts\Commerce\CheckoutIdentity;
use App\Contracts\Commerce\CheckoutMinorUnits;
use App\Contracts\Commerce\HostedCheckoutBrowserDestination;
use App\Contracts\Commerce\HostedCheckoutResolver;
use App\Models\Organization;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\MissingAppKeyException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Finance\Models\HostedCheckoutBuyerRequest;
use Modules\Finance\Models\HostedCheckoutCaptureObservation;
use Modules\Finance\Models\HostedCheckoutDispatchClaim;
use Modules\Finance\Models\HostedCheckoutDispatchPreflight;
use Modules\Finance\Models\HostedCheckoutReservation;
use Modules\Finance\Models\HostedCheckoutSession;

final class BuyerCheckoutEligibility
{
    public function __construct(private readonly HostedCheckoutResolver $checkouts, private readonly CheckoutFinancePreflight $finance,
        private readonly CheckoutDigitalEvidence $digital, private readonly CheckoutFileEligibility $files, private readonly CheckoutDigitalPreflight $digitalPreflight, private readonly CheckoutPurposePreflight $purpose, private readonly AutomaticCheckoutExecutionAuthority $automatic) {}

    public function browserAvailable(string $currency): bool
    {
        $provider = $this->checkouts->selected();
        $context = $provider->contextForCurrency($currency);

        return $provider instanceof HostedCheckoutBrowserDestination && $context !== null && $context->mode === 'sandbox' && $provider->supportsBrowserDestination($context);
    }

    public function candidate(BuyerCheckoutFacts $facts): ?BuyerCheckoutCandidate
    {
        if (! BuyerCheckoutGate::enabled() || ! OrderIncomeScope::supportsAutomatic($facts->order) || $facts->billing === null || $facts->billing->state !== 'collectible'
            || $facts->holds === null || $facts->holds->activeCount !== 0 || $facts->holds->lineId !== $facts->order->lineId || $facts->holds->revision < 0) {
            return null;
        }
        $reservation = HostedCheckoutReservation::query()->where('organization_id', $facts->order->organizationId)->where('order_id', $facts->order->orderId)->lockForUpdate()->first();
        if ($reservation === null || ! CheckoutReservationFacts::matches($reservation, $facts->billing, $facts->order)) {
            return null;
        }
        if ($reservation->automatic_execution_id !== null && $facts->order->origin !== 'training') {
            $org = Organization::query()->whereKey($facts->order->organizationId)->first();
            if ($org === null || ! $this->automatic->reservationCurrent($org, $reservation)) {
                return null;
            }
        }
        try {
            if (CheckoutMinorUnits::fromAcceptedDecimal($facts->billing->remaining, $facts->order->minorUnits) !== $reservation->amount_minor) {
                return null;
            }
        } catch (InvalidArgumentException) {
            return null;
        }
        $provider = $this->checkouts->selected();
        $context = $provider->contextForCurrency($facts->order->currency);
        if (! $provider instanceof HostedCheckoutBrowserDestination || $context === null || $context->mode !== 'sandbox' || $context->provider !== $reservation->provider
            || $context->merchant !== $reservation->merchant || $context->mode !== $reservation->mode || ! $provider->supportsBrowserDestination($context)) {
            return null;
        }
        $key = CheckoutLookupKey::configured();
        $fingerprint = DB::table('hosted_checkout_key_witness')->where('id', 1)->value('fingerprint');
        if ($key === null || ($fingerprint !== null && (! is_string($fingerprint) || ! hash_equals($fingerprint, $key->witness())))
            || ($fingerprint === null && (HostedCheckoutDispatchClaim::query()->exists() || HostedCheckoutSession::query()->exists()))) {
            return null;
        }
        $finance = $this->finance->resolve($facts->order, $facts->billing, $context);
        if ($finance === null) {
            return null;
        }
        if ($facts->order->origin === 'training') {
            if ($this->purpose->resolve($facts->order, $facts->witness, $reservation) === null) {
                return null;
            }
        } else {
            $digital = $this->digital->resolve($facts->order, $facts->witness);
            if ($digital === null) {
                return null;
            }
            if (in_array($digital->kind, [FulfilmentKind::Software, FulfilmentKind::Template], true)) {
                if (HostedCheckoutReleaseReadiness::freshnessSeconds() === null || $this->files->resolve($digital) === null) {
                    return null;
                }
            } elseif ($this->digitalPreflight->resolve($facts->order, $facts->witness, $reservation) === null) {
                return null;
            }
        }

        return new BuyerCheckoutCandidate($reservation, $provider, $context, $finance);
    }

    public function canRequest(BuyerCheckoutCandidate $candidate): bool
    {
        return $candidate->reservation->state === 'reserved' && ! HostedCheckoutDispatchClaim::query()->where('organization_id', $candidate->reservation->organization_id)->where('reservation_id', $candidate->reservation->id)->exists();
    }

    /** Metadata only; never decrypt a URL just to render a button. */
    public function readySession(BuyerCheckoutFacts $facts, BuyerCheckoutCandidate $candidate): ?HostedCheckoutSession
    {
        $r = $candidate->reservation;
        $seconds = BuyerCheckoutGate::releaseSeconds();
        if ($seconds === null || $r->state !== 'session_ready' || $facts->holds === null) {
            return null;
        }
        $request = HostedCheckoutBuyerRequest::query()->where('organization_id', $r->organization_id)->where('reservation_id', $r->id)->first();
        $claim = HostedCheckoutDispatchClaim::query()->where('organization_id', $r->organization_id)->where('reservation_id', $r->id)->first();
        if ($request === null || $request->released_at !== null || $request->buyer_user_id !== $facts->witness->buyerUserId || $claim === null || $claim->buyer_user_id !== $facts->witness->buyerUserId
            || $claim->order_line_id !== $facts->order->lineId || $claim->buyer_origin !== $facts->witness->origin || $claim->proof_kind !== $facts->witness->proofKind
            || $claim->proof_reference !== $facts->witness->proofReference || $claim->hold_revision !== $facts->holds->revision
            || $claim->claimed_at->isFuture() || $claim->claimed_at->lt($request->requested_at)) {
            return null;
        }
        $proof = HostedCheckoutDispatchPreflight::query()->where('organization_id', $r->organization_id)->where('claim_id', $claim->id)->first();
        $purpose = $this->purpose->resolve($facts->order, $facts->witness, $r);
        if ($proof === null || $purpose === null || $proof->checked_at->gt($claim->claimed_at)) {
            return null;
        }
        $finance = $candidate->finance;
        unset($finance['checked_at']);
        foreach ($finance + $purpose as $field => $value) {
            if ($proof->getAttribute($field) !== $value) {
                return null;
            }
        }
        $session = HostedCheckoutSession::query()->where('organization_id', $r->organization_id)->where('reservation_id', $r->id)->lockForUpdate()
            ->first(['id', 'organization_id', 'reservation_id', 'hosted_url_binding', 'recorded_at']);
        if ($session === null || $session->recorded_at->isFuture() || $session->recorded_at->lt($claim->claimed_at)
            || $session->recorded_at->lte(now()->subSeconds($seconds)) || $session->hosted_url_binding === null) {
            return null;
        }
        if (HostedCheckoutCaptureObservation::query()->where('organization_id', $r->organization_id)->where('reservation_id', $r->id)->exists()) {
            return null;
        }

        return $session;
    }

    public function destination(BuyerCheckoutFacts $facts, BuyerCheckoutCandidate $candidate): ?BuyerCheckoutDestination
    {
        $session = $this->readySession($facts, $candidate);
        $key = CheckoutLookupKey::configured();
        if ($session === null || $key === null) {
            return null;
        }
        $row = HostedCheckoutSession::query()->where('organization_id', $session->organization_id)->where('reservation_id', $session->reservation_id)->whereKey($session->id)->first();
        if ($row === null || $row->hosted_url_binding === null) {
            return null;
        }
        try {
            $identity = new CheckoutIdentity($candidate->context->provider, $candidate->context->merchant, $candidate->context->mode, $row->external_reference);
            $url = $row->hosted_url;
            $digest = $key->digest($identity);
            $binding = $key->urlBinding($identity, $url);
            $expected = $candidate->provider->browserDestination($identity);
        } catch (DecryptException|MissingAppKeyException) {
            return null;
        }
        $parts = parse_url($url);
        if ($digest === null || $binding === null || $expected === null || ! hash_equals($row->lookup_hmac, $digest) || ! hash_equals($row->hosted_url_binding, $binding)
            || ! hash_equals($expected, $url) || filter_var($url, FILTER_VALIDATE_URL) === false || $parts === false || ($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']) || preg_match('/[\\x00-\\x20\\x7f]/', $url) === 1 || str_contains($url, '\\')) {
            return null;
        }

        $released = HostedCheckoutBuyerRequest::query()->where('organization_id', $row->organization_id)->where('reservation_id', $row->reservation_id)
            ->where('buyer_user_id', $facts->witness->buyerUserId)->whereNull('released_at')->update(['released_at' => now()]);

        return $released === 1 ? new BuyerCheckoutDestination($url) : null;
    }

    public function confirmationReservation(BuyerCheckoutFacts $facts): ?HostedCheckoutReservation
    {
        $order = $facts->order;
        if (! OrderIncomeScope::supportsAutomatic($order)) {
            return null;
        }
        $r = HostedCheckoutReservation::query()->where('organization_id', $order->organizationId)->where('order_id', $order->orderId)->lockForUpdate()->first();
        if ($r === null || ($order->origin === 'training' && $r->automatic_execution_id === null) || $r->mode !== 'sandbox' || ! in_array($r->state, ['session_ready', 'uncertain'], true) || $r->order_line_id !== $order->lineId
            || $r->order_reference !== $order->reference || $r->account_id !== $order->accountId || $r->seller_id !== $order->sellerId || $r->currency !== $order->currency
            || $r->purchase_policy_id !== $order->purchasePolicyId || $r->publication_hash !== $order->publicationHash || $r->order_total !== $order->total) {
            return null;
        }
        $request = HostedCheckoutBuyerRequest::query()->where('organization_id', $r->organization_id)->where('reservation_id', $r->id)->first();
        $claim = HostedCheckoutDispatchClaim::query()->where('organization_id', $r->organization_id)->where('reservation_id', $r->id)->first();
        if ($request === null || $request->released_at === null || $request->released_at->isFuture() || $request->buyer_user_id !== $facts->witness->buyerUserId || $claim === null
            || $claim->buyer_user_id !== $facts->witness->buyerUserId || $claim->proof_kind !== $facts->witness->proofKind || $claim->proof_reference !== $facts->witness->proofReference
            || $claim->order_line_id !== $order->lineId || $claim->buyer_origin !== $order->origin
            || ! HostedCheckoutSession::query()->where('organization_id', $r->organization_id)->where('reservation_id', $r->id)->exists()
            || HostedCheckoutCaptureObservation::query()->where('organization_id', $r->organization_id)->where('reservation_id', $r->id)->exists()) {
            return null;
        }

        return $r;
    }
}
