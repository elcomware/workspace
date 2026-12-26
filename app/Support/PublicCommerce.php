<?php

namespace App\Support;

use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/** Public commerce discovery is explicitly disabled until operational review is approved. */
final class PublicCommerce
{
    public static function enabled(): bool
    {
        return config('workspace.commerce_order_review') === true && config('session.driver') !== 'cookie' && Route::has('portal.commerce.review')
            && app(DigitalOrderAcceptance::class)->available();
    }

    /** @return array{version:string,en:string,fr:string,digest:string}|null */
    public static function guestConsent(): ?array
    {
        $version = config('workspace.commerce_guest_account_consent_version');
        $en = config('workspace.commerce_guest_account_consent_en');
        $fr = config('workspace.commerce_guest_account_consent_fr');
        if (! is_string($version) || preg_match('/\A[a-zA-Z0-9._:-]{1,80}\z/', $version) !== 1 || ! is_string($en) || ! is_string($fr) || trim($en) === '' || trim($fr) === '' || strlen($en) > 16000 || strlen($fr) > 16000) {
            return null;
        }

        $encoded = json_encode([$version, $en, $fr]);

        return $encoded === false ? null : ['version' => $version, 'en' => $en, 'fr' => $fr, 'digest' => hash('sha256', $encoded)];
    }

    public static function guestEnabled(): bool
    {
        return self::enabled() && config('workspace.commerce_guest_verification') === true && config('workspace.commerce_guest_registration') === true
            && ! Auth::guard('web')->check() && Route::has('portal.commerce.guest.show') && self::guestConsent() !== null;
    }

    public static function seller(): ?Organization
    {
        $slug = config('app.public_site_organization', 'elcomware-studio');

        return is_string($slug) && $slug !== '' ? Organization::query()->where('slug', $slug)->first() : null;
    }

    public static function buyerSeller(User $buyer): ?Organization
    {
        if (! Route::has('portal.commerce.orders') || ! $buyer->hasVerifiedEmail()) {
            return null;
        }
        $seller = self::seller();

        return $seller !== null && ! Membership::query()->where('organization_id', $seller->id)->where('user_id', $buyer->id)->exists() ? $seller : null;
    }

    public static function ordersUrl(User $buyer): ?string
    {
        return self::buyerSeller($buyer) === null ? null : route('portal.commerce.orders', [], false);
    }

    public static function reviewUrl(string $code): ?string
    {
        if (! self::enabled() || ! PublicOfferRoute::validId($code)) {
            return null;
        }
        $seller = self::seller();

        return $seller !== null && app(PreparedDigitalOffers::class)->reviewCandidate($seller->id, $code, today()->toDateString())
            ? (self::guestEnabled()
                ? route('portal.commerce.guest.show', app()->currentLocale() === 'fr' ? ['offer' => $code, 'lang' => 'fr'] : ['offer' => $code], false)
                : route('portal.commerce.review', ['offer' => $code], false))
            : null;
    }
}
