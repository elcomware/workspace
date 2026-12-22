<?php

namespace App\Support\Seeding;

use RuntimeException;

final class DemoData
{
    /** A console or configuration override cannot silently enable demo writes. */
    public static function allowed(): bool
    {
        $allowed = ['local', 'testing'];

        return in_array(app()->environment(), $allowed, true)
            && in_array(config('app.env'), $allowed, true);
    }

    public static function assertAllowed(): void
    {
        if (! self::allowed()) {
            throw new RuntimeException('Demo data may only be seeded in local or testing environments.');
        }
    }
}
