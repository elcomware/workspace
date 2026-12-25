<?php

return [
    // Bound private temporary disk use per prepared attachment. The adapter also enforces a hard ceiling.
    'max_bytes' => env('WORKSPACE_COMMERCE_DOWNLOAD_MAX_BYTES', 32 * 1024 * 1024),
];
