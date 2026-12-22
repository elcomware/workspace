<?php

return [
    'enabled' => env('GITHUB_CI_ENABLED', false),
    'private_key_file' => env('GITHUB_CI_APP_PRIVATE_KEY_FILE', ''),
    'bindings' => json_decode((string) env('GITHUB_CI_BINDINGS', '{}'), true),
];
