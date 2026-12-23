<?php

return [
    // Direct ingress is the sole activated topology until the connector gate passes.
    'ingress_topology' => env('WORKSPACE_INGRESS_TOPOLOGY', 'direct'),
    // The interim Worker cached /en -> /; keep apex rendering until rollback-compatible cutover.
    'public_apex_redirect' => env('WORKSPACE_PUBLIC_APEX_REDIRECT', false),
    // Server-side admission stays closed outside local development and testing.
    // Fortify's named routes remain registered for cache/build/Wayfinder parity.
    'public_registration' => in_array(env('APP_ENV', 'production'), ['local', 'testing'], true),
    'web_organization_creation' => in_array(env('APP_ENV', 'production'), ['local', 'testing'], true),
];
