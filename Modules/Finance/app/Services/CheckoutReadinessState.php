<?php

namespace Modules\Finance\Services;

enum CheckoutReadinessState: string
{
    case Ready = 'ready';
    case Pending = 'pending';
    case Unavailable = 'unavailable';
}
