<?php

return [
    // Emergency stop for new activations/estimates; it never hides history or disables revocation.
    'reviewed_draft_tax_estimates' => env('FINANCE_REVIEWED_DRAFT_TAX_ESTIMATES', true),
    // Integration gate: do not expose reviewed draft tax until exact issuing and settlement are shipped.
    'reviewed_draft_tax_application' => env('FINANCE_REVIEWED_DRAFT_TAX_APPLICATION', false),
    // Separate, exact order-only freeze/issue gate. No generic reviewed draft is enabled by it.
    'reviewed_order_invoice_issuance' => env('FINANCE_REVIEWED_ORDER_INVOICE_ISSUANCE', false),
];
