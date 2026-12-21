<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

final class WorkspaceTranslations
{
    /** @return array<string, string> */
    public static function forLocale(string $locale): array
    {
        $file = lang_path($locale.'.json');

        if (! File::exists($file)) {
            return [];
        }

        $version = File::hash($file, 'sha256');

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
