<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Http\Responses\SuccessfulPasswordResetLinkRequestResponse;

/** Offer the same public acknowledgement for every validly formed request. */
final class PrivatePasswordResetLinkResponse extends SuccessfulPasswordResetLinkRequestResponse implements FailedPasswordResetLinkRequestResponse
{
    public function __construct()
    {
        parent::__construct('If that address can receive a reset link, we will email instructions.');
    }
}
