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
    'web_organization_creation' => in_array(env('APP_ENV', 'production'), ['local', 'testing'], true),
    // Commerce mailbox proof is separate from public signup; no public route is wired in this foundation.
    'commerce_guest_verification' => env('WORKSPACE_COMMERCE_GUEST_VERIFICATION', false),
];
