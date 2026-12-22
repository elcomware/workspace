<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

final class WorkspaceTranslations
{
    public static function version(string $locale): string
    {
        $file = lang_path($locale.'.json');

        $hash = File::exists($file) ? File::hash($file, 'sha256') : false;

        return $hash === false ? 'missing' : $hash;
    }

    /** @return array<string, string> */
    public static function forLocale(string $locale): array
    {
        $file = lang_path($locale.'.json');
        $version = self::version($locale);

        if ($version === 'missing') {
            return [];
        }

        return Cache::remember("global:workspace-translations:{$locale}:{$version}", 86400, static function () use ($file): array {
            $translations = [];

            foreach (File::json($file) as $key => $value) {
                if (is_string($key) && is_string($value)) {
                    $translations[$key] = $value;
                }
            }

            return $translations;
        });
    }
}
