<?php

return [
    // Byte readiness is intentionally short-lived and independently checked at claim.
    'release_readiness_seconds' => (int) env('WORKSPACE_CHECKOUT_RELEASE_READINESS_SECONDS', 300),
    // Dedicated stable random 32-byte key; absent or changed key fails closed.
    // Rotating this key requires a reviewed lookup rekey, not a config-only change.
    'lookup_key' => env('WORKSPACE_CHECKOUT_LOOKUP_KEY'),
    // Local release window is not a provider expiry promise.
    'buyer_enabled' => env('WORKSPACE_CHECKOUT_BUYER_ENABLED', false),
    'buyer_release_seconds' => (int) env('WORKSPACE_CHECKOUT_BUYER_RELEASE_SECONDS', 0),
    // Independent disabled-by-default operational gate; initial internal claims are sandbox-only.
    'automatic_preparation_enabled' => env('WORKSPACE_CHECKOUT_AUTOMATIC_PREPARATION_ENABLED', false),
    'dispatch_enabled' => env('WORKSPACE_CHECKOUT_DISPATCH_ENABLED', false),
    // Independent authoritative read gate; existing funds may be observed after dispatch is disabled.
    'reconciliation_enabled' => env('WORKSPACE_CHECKOUT_RECONCILIATION_ENABLED', false),
    'confirmation_enabled' => env('WORKSPACE_CHECKOUT_CONFIRMATION_ENABLED', false),
];
