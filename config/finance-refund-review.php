<?php

return [
    // Review capacity only: never a refund instruction or monetary execution gate.
    'enabled' => env('FINANCE_MANUAL_REFUND_REVIEW_ENABLED', false),
];
