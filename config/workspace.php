<?php

return [
    // The tunnel contract is opt-in and assumes a separately qualified trusted transport.
    'ingress_topology' => env('WORKSPACE_INGRESS_TOPOLOGY', 'direct'),
    'tunnel_transport' => env('WORKSPACE_TUNNEL_TRANSPORT'),
    // The interim Worker cached /en -> /; keep apex rendering until rollback-compatible cutover.
    'public_apex_redirect' => env('WORKSPACE_PUBLIC_APEX_REDIRECT', false),
    // Server-side admission stays closed outside local development and testing.
    // Fortify's named routes remain registered for cache/build/Wayfinder parity.
    'public_registration' => in_array(env('APP_ENV', 'production'), ['local', 'testing'], true),
    // Explicit launch gate for signed-in digital order review and acceptance; no payment processing.
    'commerce_order_review' => env('WORKSPACE_COMMERCE_ORDER_REVIEW', false),
    'training_checkout_enabled' => env('WORKSPACE_TRAINING_CHECKOUT_ENABLED', false),
    // Explicit opt-in queue only; no synchronous rendering in a buyer request.
    'commerce_generation_dispatch' => env('WORKSPACE_COMMERCE_GENERATION_DISPATCH', false),
    'web_organization_creation' => in_array(env('APP_ENV', 'production'), ['local', 'testing'], true),
    // Commerce mailbox proof is separate from public signup; no public route is wired in this foundation.
    'commerce_guest_verification' => env('WORKSPACE_COMMERCE_GUEST_VERIFICATION', false),
    'commerce_guest_registration' => env('WORKSPACE_COMMERCE_GUEST_REGISTRATION', false),
    'commerce_guest_account_consent_version' => env('WORKSPACE_COMMERCE_GUEST_ACCOUNT_CONSENT_VERSION'),
    'commerce_guest_account_consent_en' => env('WORKSPACE_COMMERCE_GUEST_ACCOUNT_CONSENT_EN'),
    'commerce_guest_account_consent_fr' => env('WORKSPACE_COMMERCE_GUEST_ACCOUNT_CONSENT_FR'),
    'commerce_guest_sensitive_retention_minutes' => env('WORKSPACE_COMMERCE_GUEST_SENSITIVE_RETENTION_MINUTES', 0),
];
