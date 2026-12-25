<?php

namespace Modules\Portal\Services\Commerce\Lifecycle;

/** Local restriction only: WindowOpen is NOT buyer authorization or verified settlement. */
enum LocalEntitlementState: string
{
    case NotStarted = 'not_started';
    case WindowOpen = 'window_open';
    case Held = 'held';
    case Expired = 'expired';
    case Revoked = 'revoked';
}
