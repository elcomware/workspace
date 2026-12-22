<?php

return [
    // Emergency stop for new activations and estimates. Revocation and history remain available.
    'reviewed_draft_estimates' => env('PAYROLL_REVIEWED_DRAFT_ESTIMATES', true),
];
