<?php

return [
    // Byte readiness is intentionally short-lived and independently checked at claim.
    'release_readiness_seconds' => (int) env('WORKSPACE_CHECKOUT_RELEASE_READINESS_SECONDS', 300),
    // Dedicated stable random 32-byte key; absent or changed key fails closed.
    // Rotating this key requires a reviewed lookup rekey, not a config-only change.
    'lookup_key' => env('WORKSPACE_CHECKOUT_LOOKUP_KEY'),
    // Independent disabled-by-default operational gate; initial internal claims are sandbox-only.
    'dispatch_enabled' => env('WORKSPACE_CHECKOUT_DISPATCH_ENABLED', false),
    // Independent authoritative read gate; existing funds may be observed after dispatch is disabled.
    'reconciliation_enabled' => env('WORKSPACE_CHECKOUT_RECONCILIATION_ENABLED', false),
    'confirmation_enabled' => env('WORKSPACE_CHECKOUT_CONFIRMATION_ENABLED', false),
];
