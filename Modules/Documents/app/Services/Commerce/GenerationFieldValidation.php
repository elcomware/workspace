<?php

namespace Modules\Documents\Services\Commerce;

/** Common exact safe contact field validation for reviewed document templates. */
final class GenerationFieldValidation
{
    public static function validWebsite(string $url): bool
    {
        if (! str_starts_with($url, 'https://') || str_contains($url, '\\') || strlen($url) > 180 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? null) !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return false;
        }
        $host = $parts['host'] ?? '';

        return preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z][a-z0-9-]{0,61}[a-z0-9])$/iD', $host) === 1;
    }
}
