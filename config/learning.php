<?php

return [
    'registration_notifications_enabled' => env('WORKSPACE_LEARNING_REGISTRATION_NOTIFICATIONS', false),
    // Only the designated Elcomware organisation uses the built-in company
    // mark and tagline. Other organisations retain their own issuer name.
    'verification_base_url' => env('LEARNING_VERIFICATION_BASE_URL'),
    'brand_organization' => env('LEARNING_BRAND_ORGANIZATION', 'elcomware-studio'),
    'brand_name' => env('LEARNING_BRAND_NAME', 'Elcomware'),
    'brand_tagline_en' => env('LEARNING_BRAND_TAGLINE_EN', 'Built for how you work'),
    'brand_tagline_fr' => env('LEARNING_BRAND_TAGLINE_FR', 'Pensé pour votre métier'),
];
