<?php

namespace App\Contracts\Commerce;

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Str;

/** Current-key, domain-separated private lookup witness. Rotation denies older proof, never email matching. */
final class VerifiedEmailFingerprint
{
    public static function for(#[\SensitiveParameter] string $email): ?string
    {
        $normalized = Str::lower(trim($email));
        if ($normalized === '' || strlen($normalized) > 254 || filter_var($normalized, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        $key = config('app.key');
        $cipher = config('app.cipher');
        if (! is_string($key) || ! is_string($cipher)) {
            return null;
        }
        $key = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        if (! is_string($key) || ! Encrypter::supported($key, $cipher)) {
            return null;
        }
        $domainKey = hash_hmac('sha256', 'elcomware-commerce-email-fingerprint-v1', $key, true);

        return 'v1:'.hash_hmac('sha256', $normalized, $domainKey);
    }
}
