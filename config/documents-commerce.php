<?php

return [
    // Empty by default. Only an explicitly reviewed exact organization/template version and
    // retention setting can expose the internal generation capability; no public product is created.
    // Entries are keyed by organization ID and require version, template_fingerprint,
    // review_reference and retention_minutes (15–1440); do not populate without actual review.
    'reviewed_signatures' => [],

    // Printable A4 HTML only; separate version review, no logo or PDF server feature.
    'reviewed_letterheads' => [],
];
