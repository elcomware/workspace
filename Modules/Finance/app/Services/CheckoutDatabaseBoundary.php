<?php

namespace Modules\Finance\Services;

use Illuminate\Support\Facades\DB;

/** Reobserve the transaction boundary at the moment immediately before outside-service I/O. */
final class CheckoutDatabaseBoundary
{
    public static function outsideTransaction(): bool
    {
        return DB::transactionLevel() === 0;
    }
}
