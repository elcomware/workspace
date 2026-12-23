<?php

namespace Modules\Strategy\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use JsonException;

final class B4wCompanyReviewToken
{
    private const TYPE = 'strategy.b4w.company.review.v1';

    /** @param array<string,mixed> $capture */
    public static function digest(array $capture): string
    {
        // In current B4wCompanyEvidence as_of is a DAY, retained below.
        // No transient wall-clock timestamp is in capture today. If publication
        // decoration is passed by mistake, normalize only its known ephemeral field.
        unset($capture['capture_started_at']);

        return hash('sha256', json_encode(self::canonical($capture), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    }

    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as $key => $child) {
            $value[$key] = self::canonical($child);
        }

        return $value;
    }

    public function seal(int $org, int $actor, int $plan, int $year, int $version, ?int $prior, string $digest): string
    {
        return Crypt::encryptString(json_encode([
            'type' => self::TYPE, 'org' => $org, 'actor' => $actor, 'plan' => $plan,
            'year' => $year, 'version' => $version, 'prior' => $prior,
            'expires' => now()->getTimestamp() + 600, 'digest' => $digest,
        ], JSON_THROW_ON_ERROR));
    }

    /** @return array{year:int,version:int,prior:?int,expires:int,digest:string} */
    public function open(#[\SensitiveParameter] string $token, int $org, int $actor, int $plan): array
    {
        if (strlen($token) > 2048 || $token === '') {
            self::stale();
        }
        try {
            $v = json_decode(Crypt::decryptString($token), true, 16, JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            self::stale();
        }
        if (! is_array($v) || ($v['type'] ?? null) !== self::TYPE
            || ($v['org'] ?? null) !== $org || ($v['actor'] ?? null) !== $actor || ($v['plan'] ?? null) !== $plan
            || ! is_int($v['year'] ?? null) || $v['year'] < 1900 || $v['year'] > 9999
            || ! is_int($v['version'] ?? null) || $v['version'] < 1
            || ! array_key_exists('prior', $v) || ($v['prior'] !== null && (! is_int($v['prior']) || $v['prior'] < 1))
            || ! is_int($v['expires'] ?? null)
            || ! is_string($v['digest'] ?? null) || preg_match('/^[a-f0-9]{64}$/D', $v['digest']) !== 1) {
            self::stale();
        }
        self::current($v['expires']);

        return ['year' => $v['year'], 'version' => $v['version'], 'prior' => $v['prior'], 'expires' => $v['expires'], 'digest' => $v['digest']];
    }

    public static function current(int $expires): void
    {
        if (now()->getTimestamp() >= $expires) {
            self::stale();
        }
    }

    public static function stale(): never
    {
        throw ValidationException::withMessages(['publication' => __('This review expired or changed. Review the scorecard again.')]);
    }
}
