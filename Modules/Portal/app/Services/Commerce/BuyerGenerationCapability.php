<?php

namespace Modules\Portal\Services\Commerce;

use App\Contracts\Commerce\GenerationGrantWitness;
use Modules\Portal\Models\CommerceEntitlementGrant;

/** The buyer form and attachment name are paired with an exact reviewed supported capability. */
final class BuyerGenerationCapability
{
    public static function signatureWitness(GenerationGrantWitness $witness): bool
    {
        return self::signature($witness->capabilityKey, $witness->capabilityVersion, $witness->format, $witness->quota);
    }

    public static function signatureGrant(CommerceEntitlementGrant $grant): bool
    {
        $delivery = $grant->delivery;
        $capability = $delivery['capability'] ?? null;
        if (! is_array($capability)) {
            return false;
        }

        return self::signature($capability['key'] ?? null, $capability['version'] ?? null,
            $delivery['outputFormat'] ?? null, $delivery['generationQuota'] ?? null);
    }

    private static function signature(mixed $key, mixed $version, mixed $format, mixed $quota): bool
    {
        return $key === 'html-email-signature' && $version === 'signature-table-v1' && $format === 'html' && $quota === 1;
    }
}
