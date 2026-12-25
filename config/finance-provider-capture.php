<?php

return [
    // Capture accounting is unavailable until policy, invoice posting, provider authority and operator approval are ready.
    'enabled' => env('FINANCE_PROVIDER_CAPTURE_ENABLED', false),
];
