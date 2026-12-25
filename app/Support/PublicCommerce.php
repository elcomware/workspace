<?php

namespace App\Support;

use App\Contracts\Catalogue\PreparedDigitalOffers;
use App\Contracts\Sales\DigitalOrderAcceptance;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/** Public commerce discovery is explicitly disabled until operational review is approved. */
final class PublicCommerce
{
    public static function enabled(): bool
    {
        return config('workspace.commerce_order_review') === true && config('session.driver') !== 'cookie' && Route::has('portal.commerce.review')
            && app(DigitalOrderAcceptance::class)->available();
    }

    public static function seller(): ?Organization
    {
        $slug = config('app.public_site_organization', 'elcomware-studio');

        return is_string($slug) && $slug !== '' ? Organization::query()->where('slug', $slug)->first() : null;
    }

    public static function ordersUrl(User $buyer): ?string
    {
        if (! Route::has('portal.commerce.orders') || ! $buyer->hasVerifiedEmail()) {
            return null;
        }
        $seller = self::seller();

        return $seller !== null && ! Membership::query()->where('organization_id', $seller->id)->where('user_id', $buyer->id)->exists()
            ? route('portal.commerce.orders', [], false) : null;
    }

    public static function reviewUrl(string $code): ?string
    {
        if (! self::enabled() || ! PublicOfferRoute::validId($code)) {
            return null;
        }
        $seller = self::seller();

        return $seller !== null && app(PreparedDigitalOffers::class)->reviewCandidate($seller->id, $code, today()->toDateString())
            ? route('portal.commerce.review', ['offer' => $code], false)
            : null;
    }
}
