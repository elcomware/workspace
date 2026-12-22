<?php

namespace App\Support\Numbering;

use InvalidArgumentException;

/** A configured reference pattern requires a scope value that the caller did not supply. */
final class MissingNumberingScope extends InvalidArgumentException {}
