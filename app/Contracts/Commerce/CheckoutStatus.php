<?php

namespace App\Contracts\Commerce;

/** Authoritative provider payment status, not accounting settlement or download entitlement. */
enum CheckoutStatus: string
{
    case Pending = 'pending';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
    case Failed = 'failed';
}
