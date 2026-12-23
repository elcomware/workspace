<?php

namespace Modules\Delivery\Services\PersonalWork;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/** Positive, canonical ISO civil dates, independent of server timezone. */
final class CivilDate
{
    public static function parse(string $date): DateTimeImmutable
    {
        if (! preg_match('/^(?!0000)[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date)) {
            throw new InvalidArgumentException('Invalid calendar date.');
        }
        $value = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));
        if ($value === false || $value->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('Invalid calendar date.');
        }

        return $value;
    }
}
