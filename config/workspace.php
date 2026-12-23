<?php

return [
    // Direct ingress is the sole activated topology until the connector gate passes.
    'ingress_topology' => env('WORKSPACE_INGRESS_TOPOLOGY', 'direct'),
    // Server-side admission stays closed outside local development and testing.
    // Fortify's named routes remain registered for cache/build/Wayfinder parity.
    'public_registration' => in_array(env('APP_ENV', 'production'), ['local', 'testing'], true),
    'web_organization_creation' => in_array(env('APP_ENV', 'production'), ['local', 'testing'], true),
];
