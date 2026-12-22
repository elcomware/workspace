<?php

namespace Modules\Catalogue\Support;

use App\Models\Organization;
use Modules\Catalogue\Models\Offer;

/** An offer code reserves its public alias independently of publication. */
final class PublicOfferCode
{
    public const SQL = "replace(code, '_', '-')";

    public static function forCode(string $code): string
    {
        return str_replace('_', '-', $code);
    }

    /** Acquire inside the create transaction shared by both code allocation paths. */
    public static function lock(Organization $organization): void
    {
        Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail(['id']);
    }

    public static function inUse(Organization $organization, string $code): bool
    {
        return Offer::query()
            ->where('organization_id', $organization->id)
            ->whereRaw(self::SQL.' = ?', [self::forCode($code)])
            ->exists();
    }
}
