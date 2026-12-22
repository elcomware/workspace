<?php

namespace App\Http\Responses;

use Laravel\Fortify\Http\Responses\FailedPasswordResetResponse;

/** An invalid, mismatched or expired token never discloses account state. */
final class PrivatePasswordResetFailure extends FailedPasswordResetResponse
{
    public function __construct()
    {
        parent::__construct('The password reset link is invalid or expired.');
    }
}
