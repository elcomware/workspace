<?php

return [
    // Review capacity only: never a refund instruction or monetary execution gate.
    'enabled' => env('FINANCE_MANUAL_REFUND_REVIEW_ENABLED', false),
    // Recognize only independently verified, already posted outgoing returns. Never initiate a bank transfer.
    'return_enabled' => env('FINANCE_MANUAL_REFUND_RETURN_ENABLED', false),
];
