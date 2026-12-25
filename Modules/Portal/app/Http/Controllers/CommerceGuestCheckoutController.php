<?php

namespace Modules\Portal\Http\Controllers;

use App\Contracts\Catalogue\PreparedDigitalOffer;
use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Models\Organization;
use App\Support\PublicCommerce;
use App\Support\PublicOfferRoute;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Portal\Services\CommerceGuestChallenges;
use Modules\Portal\Services\CommerceGuestRegistration;
use Symfony\Component\HttpFoundation\Response;

final class CommerceGuestCheckoutController
{
    private const SESSION_KEY = 'commerce.guest_review';

    public function __construct(private readonly PreparedDigitalOffers $offers, private readonly CommerceGuestChallenges $proofs, private readonly CommerceGuestRegistration $registration) {}

    public function show(Request $request, string $offer): Response
    {
        [$seller, $product, $consent] = $this->context($offer);
        $language = app()->currentLocale() === 'fr' ? 'fr' : 'en';
        $cleanQuery = $language === 'fr' ? ['lang' => 'fr'] : [];
        if ($request->query() !== $cleanQuery) {
            return self::private(redirect()->route('portal.commerce.guest.show', ['offer' => $offer, ...$cleanQuery]));
        }
        $request->session()->put('commerce.guest_locale', $language);
        $review = $this->review($request, $seller, $product, $consent['digest']);
        if ($review === null) {
            $review = ['id' => (string) Str::uuid(), 'organization' => $seller->id, 'offer' => $offer, 'digest' => $product->intentFingerprint(), 'consent' => $consent['digest'], 'expires' => now()->addHour()->timestamp, 'step' => 'email'];
            $request->session()->put(self::SESSION_KEY, $review);
        }
        if ($review['step'] === 'credentials' && ! $this->proved($seller, $review)) {
            $review['step'] = 'code';
            unset($review['challenge'], $review['secret']);
            $request->session()->put(self::SESSION_KEY, $review);
        }
        $request->session()->put('url.intended', route('portal.commerce.review', ['offer' => $offer], false));
        $purchase = $product->purchase;

        return self::private(Inertia::render('portal/commerce-guest', [
            'step' => $review['step'],
            'product' => ['titleEn' => $purchase->titleEn, 'titleFr' => $purchase->titleFr, 'scopeEn' => $purchase->scopeEn, 'scopeFr' => $purchase->scopeFr, 'currency' => $purchase->currency, 'minorUnits' => $purchase->minorUnits, 'total' => $purchase->total],
            'consent' => ['version' => $consent['version'], 'textEn' => $consent['en'], 'textFr' => $consent['fr']],
            'offerUrl' => '/'.$language.'/offers/'.$offer.'/',
            'requestUrl' => route('portal.commerce.guest.request', ['offer' => $offer], false),
            'verifyUrl' => route('portal.commerce.guest.verify', ['offer' => $offer], false),
            'registrationUrl' => route('portal.commerce.guest.register', ['offer' => $offer], false),
            'loginUrl' => route('login', [], false),
        ])->toResponse($request));
    }

    public function requestProof(Request $request, string $offer): JsonResponse
    {
        [$seller, $product, $consent] = $this->context($offer);
        $review = $this->review($request, $seller, $product, $consent['digest']);
        if ($review === null || $review['step'] === 'credentials') {
            return $this->unavailable();
        }
        $email = $request->input('email');
        // A uniform response does not reveal whether a mailbox was eligible, registered or throttled.
        if (is_string($email) && strlen($email) <= 255) {
            $language = str_starts_with(app()->currentLocale(), 'fr') ? 'fr' : 'en';
            $this->proofs->request($seller, $review['id'], $offer, $product->purchase->currency, $review['digest'], trim($email), $language, (string) $request->ip());
        }
        $review['step'] = 'code';
        $request->session()->put(self::SESSION_KEY, $review);

        return $this->json(['step' => 'code']);
    }

    public function verify(Request $request, string $offer): JsonResponse
    {
        $code = $request->isJson() ? $request->json('code') : null;
        $request->replace([]); // Do not retain mail proof in the input bag, flash, or validation payload.
        [$seller, $product, $consent] = $this->context($offer);
        $review = $this->review($request, $seller, $product, $consent['digest']);
        if ($review === null || $review['step'] !== 'code' || ! is_string($code) || strlen($code) > 105 || preg_match('/\\A([a-f0-9-]{36})\\.([a-f0-9]{64})\\z/', trim($code), $parts) !== 1) {
            return $this->unavailable();
        }
        $proof = $this->proofs->verify($seller, $review['id'], $parts[1], $parts[2], (string) $request->ip());
        if ($proof === null) {
            return $this->unavailable();
        }
        $request->session()->regenerate(true);
        $review['step'] = 'credentials';
        $review['challenge'] = $proof->challengeId;
        $review['secret'] = $proof->sessionSecret();
        $request->session()->put(self::SESSION_KEY, $review);

        return $this->json(['step' => 'credentials']);
    }

    public function register(Request $request, string $offer): JsonResponse
    {
        $name = $request->isJson() ? $request->json('name') : null;
        $password = $request->isJson() ? $request->json('password') : null;
        $confirmation = $request->isJson() ? $request->json('password_confirmation') : null;
        $accepted = $request->isJson() ? $request->json('accepted') : null;
        $request->replace([]); // Credentials never enter old-input or redirect validation.
        [$seller, $product, $consent] = $this->context($offer);
        $review = $this->review($request, $seller, $product, $consent['digest']);
        if ($review === null || $review['step'] !== 'credentials' || ! $this->proved($seller, $review) || $accepted !== true) {
            return $this->unavailable();
        }
        if (! is_string($name) || ! is_string($password) || ! is_string($confirmation) || strlen($name) > 1020 || strlen($password) > 512 || strlen($confirmation) > 512 || ! isset($review['challenge'], $review['secret'])) {
            return $this->unavailable();
        }
        try {
            $result = $this->registration->register($seller, $review['id'], $review['challenge'], $review['secret'], trim($name), $password, $confirmation, $consent['version'], true);
        } catch (ValidationException) {
            // Never let credential validation enter the redirect/old-input or error reporting pipeline.
            return $this->json(['message' => __('commerce-guest.credentials_invalid')], 422);
        }
        if ($result === null) {
            return $this->unavailable();
        }
        $request->session()->forget([self::SESSION_KEY, 'commerce.guest_locale']);
        $request->session()->regenerate(true);
        $request->session()->put('url.intended', route('portal.commerce.review', ['offer' => $offer], false));

        return $this->json(['next' => route('login', [], false)]);
    }

    /** @return array{Organization,PreparedDigitalOffer,array{version:string,en:string,fr:string,digest:string}} */
    private function context(string $offer): array
    {
        abort_unless(PublicCommerce::guestEnabled() && PublicOfferRoute::validId($offer), 404);
        $seller = PublicCommerce::seller();
        $consent = PublicCommerce::guestConsent();
        abort_if($seller === null || $consent === null, 404);
        $product = $this->offers->findCurrent($seller->id, $offer, today()->toDateString());
        abort_if($product === null || str_replace('_', '-', $product->purchase->offerCode) !== $offer, 404);

        return [$seller, $product, $consent];
    }

    /** @return array{id:string,organization:int,offer:string,digest:string,consent:string,expires:int,step:string,challenge?:string,secret?:string}|null */
    private function review(Request $request, Organization $seller, PreparedDigitalOffer $product, string $digest): ?array
    {
        $review = $request->session()->get(self::SESSION_KEY);
        if (! is_array($review) || ($review['organization'] ?? null) !== $seller->id || ($review['offer'] ?? null) !== str_replace('_', '-', $product->purchase->offerCode) || ($review['digest'] ?? null) !== $product->intentFingerprint() || ($review['consent'] ?? null) !== $digest || ! is_string($review['id'] ?? null) || ! is_int($review['expires'] ?? null) || $review['expires'] <= now()->timestamp || ! in_array($review['step'] ?? null, ['email', 'code', 'credentials'], true)) {
            return null;
        }
        $result = ['id' => $review['id'], 'organization' => $seller->id, 'offer' => $review['offer'], 'digest' => $review['digest'], 'consent' => $digest, 'expires' => $review['expires'], 'step' => $review['step']];
        if (is_string($review['challenge'] ?? null) && is_string($review['secret'] ?? null)) {
            $result['challenge'] = $review['challenge'];
            $result['secret'] = $review['secret'];
        }

        return $result;
    }

    /** @param array{id:string,challenge?:string,secret?:string} $review */
    private function proved(Organization $seller, array $review): bool
    {
        return isset($review['challenge'], $review['secret']) && $this->proofs->currentProof($seller, $review['id'], $review['challenge'], $review['secret']);
    }

    /** @param array<string,string> $data */
    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex', 'Referrer-Policy' => 'no-referrer']);
    }

    private function unavailable(): JsonResponse
    {
        return $this->json(['message' => __('commerce-guest.unavailable')], 422);
    }

    private static function private(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }
}
