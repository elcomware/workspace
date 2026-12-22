<?php

namespace App\Http;

/** Bounded acquisition labels only; never stores a raw location, IP or visitor history. */
final class PublicEnquiryTracking
{
    public static function token(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/D', $value) === 1 ? strtolower($value) : null;
    }

    public static function origin(mixed $value): ?string
    {
        if (! is_string($value) || strlen($value) > 2048 || preg_match('/[\x00-\x20\x7f\\\\]/', $value) === 1) {
            return null;
        }
        $parts = parse_url($value);
        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        if (! in_array($scheme, ['https', 'http'], true) || strlen($host) > 253
            || ! str_contains($host, '.') || preg_match('/^[0-9.]+$/D', $host) === 1 || filter_var($host, FILTER_VALIDATE_IP) !== false
            || ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            return null;
        }
        // Store the public web origin only. Ports, if non-default, are retained as part of the origin.
        $port = $parts['port'] ?? null;
        $default = ($scheme === 'https' ? 443 : 80);

        return $scheme.'://'.$host.($port === null || $port === $default ? '' : ':'.$port);
    }
}
