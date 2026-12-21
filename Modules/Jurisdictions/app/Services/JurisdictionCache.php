<?php

namespace Modules\Jurisdictions\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class JurisdictionCache
{
    public const string COUNTRIES_KEY = 'global:jurisdictions:countries';

    public static function accountsKey(string $code): string
    {
        return 'global:jurisdictions:accounts:'.$code;
    }

    public static function flush(): void
    {
        Cache::forget(self::COUNTRIES_KEY);

        foreach (DB::table('jurisdiction_packs')->pluck('code') as $code) {
            if (is_string($code)) {
                Cache::forget(self::accountsKey($code));
            }
        }
    }
}
