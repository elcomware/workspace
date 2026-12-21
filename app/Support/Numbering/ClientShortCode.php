<?php

namespace App\Support\Numbering;

use Illuminate\Support\Str;

/**
 * Suggests the short code of a client: 3 or 4 capital letters that start its project references
 * (for example LOM-01). Pure function, no state.
 */
final class ClientShortCode
{
    public static function isValid(string $code): bool
    {
        return preg_match('/^[A-Z]{3,4}$/', $code) === 1;
    }

    /**
     * @param  array<array-key, mixed>  $taken  codes already used by other clients of the organisation
     */
    public static function suggest(string $name, array $taken): string
    {
        $letters = strtoupper((string) preg_replace('/[^A-Za-z]/', '', Str::ascii($name)));
        $letters = str_pad($letters, 3, 'X');
        $used = array_flip(array_map(static fn (mixed $code): string => strtoupper(is_string($code) ? $code : ''), $taken));

        $candidates = [substr($letters, 0, 3), substr($letters, 0, 4)];
        foreach (range('A', 'Z') as $extra) {
            $candidates[] = substr($letters, 0, 3).$extra;
        }
        // Skip letters of the name one by one: LOMEACADEMY -> LOM, LOME, LOMA, LOMC...
        for ($i = 3; $i < strlen($letters); $i++) {
            $candidates[] = substr($letters, 0, 2).$letters[$i];
        }

        foreach ($candidates as $candidate) {
            if (! isset($used[$candidate])) {
                return $candidate;
            }
        }

        do {
            $candidate = Str::upper(Str::random(4));
            $candidate = (string) preg_replace('/[^A-Z]/', 'Z', $candidate);
        } while (isset($used[$candidate]));

        return $candidate;
    }
}
