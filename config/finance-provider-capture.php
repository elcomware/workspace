<?php

return [
    // Capture accounting is unavailable until policy, invoice posting, provider authority and operator approval are ready.
    'enabled' => env('FINANCE_PROVIDER_CAPTURE_ENABLED', false),
    // Trusted worker orchestration is separately gated until staging and configuration are approved.
    'automatic_finalize' => env('FINANCE_PROVIDER_CAPTURE_AUTO_FINALIZE_ENABLED', false),
];
