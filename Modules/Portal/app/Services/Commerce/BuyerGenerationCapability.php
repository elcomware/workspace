<?php

namespace Modules\Portal\Services\Commerce;

use App\Contracts\Commerce\GenerationGrantWitness;
use Modules\Portal\Models\CommerceEntitlementGrant;

/** Each buyer form and attachment name is paired with its exact reviewed capability version. */
final class BuyerGenerationCapability
{
    public static function formForWitness(GenerationGrantWitness $witness): ?string
    {
        return self::form($witness->capabilityKey, $witness->capabilityVersion, $witness->format, $witness->quota);
    }

    public static function formForGrant(CommerceEntitlementGrant $grant): ?string
    {
        $delivery = $grant->delivery;
        $capability = $delivery['capability'] ?? null;
        if (! is_array($capability)) {
            return null;
        }

        return self::form($capability['key'] ?? null, $capability['version'] ?? null,
            $delivery['outputFormat'] ?? null, $delivery['generationQuota'] ?? null);
    }

    private static function form(mixed $key, mixed $version, mixed $format, mixed $quota): ?string
    {
        if ($format !== 'html' || $quota !== 1) {
            return null;
        }

        return match (true) {
            $key === 'html-email-signature' && $version === 'signature-table-v1' => 'signature',
            $key === 'html-print-letterhead' && $version === 'letterhead-a4-v1' => 'letterhead',
            default => null,
        };
    }

    public static function filename(string $form): ?string
    {
        return match ($form) {
            'signature' => 'signature.html',
            'letterhead' => 'letterhead.html',
            default => null,
        };
    }
}
