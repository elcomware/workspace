<?php

namespace App\Contracts\Commerce;

use RuntimeException;

/** No provider details, secrets, tokens or personal information in exception text. */
final class CheckoutUnavailable extends RuntimeException {}
