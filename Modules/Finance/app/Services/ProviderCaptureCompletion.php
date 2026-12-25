<?php

namespace Modules\Finance\Services;

/** Internal worker result, never a browser-return assertion or public grant. */
enum ProviderCaptureCompletion: string
{
    case Unavailable = 'unavailable';
    case AwaitingProvider = 'awaiting_provider';
    case ObservedNeedsReview = 'observed_needs_review';
    case Settled = 'settled';
    case SettledDeliveryHeld = 'settled_delivery_held';
    case Fulfilled = 'fulfilled';
    case RetryRequired = 'retry_required';
}
