<?php

return [
    // Dedicated stable random 32-byte key; absent or changed key fails closed.
    // Rotating this key requires a reviewed lookup rekey, not a config-only change.
    'lookup_key' => env('WORKSPACE_CHECKOUT_LOOKUP_KEY'),
    // Independent disabled-by-default operational gate; initial internal claims are sandbox-only.
    'dispatch_enabled' => env('WORKSPACE_CHECKOUT_DISPATCH_ENABLED', false),
];
