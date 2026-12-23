<?php

namespace Modules\Integrations\Services\Google;

enum CalendarTransportState: string
{
    case Confirmed = 'confirmed';
    case Conflict = 'conflict';
    case Gone = 'gone';
    case Denied = 'denied';
    case Reauthorize = 'reauthorize';
    case Retryable = 'retryable';
    case Uncertain = 'uncertain';
    case NeedsReview = 'needs_review';
}
