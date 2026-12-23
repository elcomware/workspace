<?php

namespace Tests\Unit\Ingress;

use App\Support\Ingress\CloudflareAccessAssertion;
use InvalidArgumentException;
use OpenSSLAsymmetricKey;
use PHPUnit\Framework\TestCase;

final class CloudflareAccessAssertionTest extends TestCase
{
    private const string ISSUER = 'https://synthetic-team.cloudflareaccess.com';

    private const string AUDIENCE = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private const int NOW = 1760000000;

    private static OpenSSLAsymmetricKey $first;

    private static OpenSSLAsymmetricKey $second;

    private static string $firstPem;

    private static string $secondPem;

    public static function setUpBeforeClass(): void
    {
        self::$first = self::key(2048);
        self::$second = self::key(2048);
        self::$firstPem = self::publicPem(self::$first);
        self::$secondPem = self::publicPem(self::$second);
    }

    public function test_it_accepts_only_verified_single_application_assertions_and_supports_explicit_key_rotation(): void
    {
        $old = $this->verifier();
        $both = new CloudflareAccessAssertion(self::ISSUER, self::AUDIENCE, [
            'old-key' => self::$firstPem, 'next-key' => self::$secondPem,
        ]);
        $next = new CloudflareAccessAssertion(self::ISSUER, self::AUDIENCE, ['next-key' => self::$secondPem]);

        $a = $this->token();
        $b = $this->token(header: ['kid' => 'next-key'], key: self::$second);
        $this->assertTrue($old->verifies($a, self::NOW));
        $this->assertFalse($old->verifies($b, self::NOW));
        $this->assertTrue($both->verifies($a, self::NOW));
        $this->assertTrue($both->verifies($b, self::NOW));
        $this->assertFalse($next->verifies($a, self::NOW));
        $this->assertTrue($next->verifies($b, self::NOW));
        $this->assertTrue($old->verifies($this->token(claims: ['aud' => self::AUDIENCE]), self::NOW));
        $this->assertTrue($old->verifies($this->token(claims: ['nbf' => self::NOW]), self::NOW));

        $h = '{"kid":"old-key","alg":"RS256"}';
        $claims = $this->claims();
        $claims['custom'] = ['ignored' => 'quote " : { brackets [ backslash \\'];
        $this->assertTrue($old->verifies($this->signRaw($h, json_encode($claims, JSON_THROW_ON_ERROR)), self::NOW));
    }

    public function test_it_denies_wrong_algorithm_key_signature_and_untrusted_header_or_encoding(): void
    {
        $v = $this->verifier();
        foreach ([
            ['alg' => 'none'], ['alg' => 'HS256'], ['alg' => 'PS256'], ['alg' => 'RS384'],
            ['alg' => ['RS256']], ['alg' => null], ['kid' => 'missing'], ['kid' => ''],
            ['kid' => ['old-key']], ['kid' => str_repeat('x', 129)], ['typ' => 'not-JWT'],
            ['typ' => null], ['jku' => 'https://untrusted.invalid/key'], ['x5u' => 'file:///tmp/key'],
            ['jwk' => ['kty' => 'RSA']], ['x5c' => ['untrusted']], ['crit' => ['b64']], ['b64' => false],
        ] as $header) {
            $this->assertFalse($v->verifies($this->token(header: $header), self::NOW));
        }
        $this->assertFalse($v->verifies($this->token(key: self::$second), self::NOW));

        $token = $this->token();
        [$h, $c, $s] = explode('.', $token);
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789-_';
        $last = strpos($alphabet, substr($s, -1));
        self::assertIsInt($last);
        // A 2048-bit RSA signature encodes to length 342: lower four pad
        // bits are zero. Alter them without altering decoded signature bytes.
        $this->assertSame(0, $last % 16);
        $noncanonical = substr($s, 0, -1).$alphabet[$last + 1];
        $changed = ($s[0] === 'A' ? 'B' : 'A').substr($s, 1);
        foreach ([
            '', 'a.b', $token.'.extra', $token.'=', ' '.$token,
            $h.'=.'.$c.'.'.$s, $h.'.'.$c.'=.'.$s, $h.'.'.$c.'.'.$noncanonical,
            $h.'.'.$c.'.'.$changed, $h.'.'.$c.'.'.self::b64('short'),
            $h.'.'.$c.'.'.self::b64(str_repeat('x', 513)),
            $h.'.'.$c.'.A', str_repeat('x', 16385),
        ] as $bad) {
            $this->assertFalse($v->verifies($bad, self::NOW));
        }

        $changedClaims = $this->claims();
        $changedClaims['exp'] += 60;
        $this->assertFalse($v->verifies($h.'.'.self::b64(json_encode($changedClaims, JSON_THROW_ON_ERROR)).'.'.$s, self::NOW));
    }

    public function test_it_denies_wrong_issuer_or_ambiguous_audience_and_invalid_times(): void
    {
        $v = $this->verifier();
        foreach ([
            ['iss' => 'https://synthetic-team.cloudflareaccess.com/'], ['iss' => 'http://synthetic-team.cloudflareaccess.com'],
            ['iss' => 'https://other-team.cloudflareaccess.com'], ['iss' => ['https://synthetic-team.cloudflareaccess.com']],
            ['aud' => 'wrong-audience'], ['aud' => [self::AUDIENCE, 'extra']], ['aud' => [self::AUDIENCE, self::AUDIENCE]],
            ['aud' => ['audience' => self::AUDIENCE]], ['aud' => null], ['aud' => 123],
            ['type' => 'org'], ['type' => ['app']], ['type' => null], ['type' => 'APP'], ['type' => 1],
            ['exp' => self::NOW], ['exp' => self::NOW - 1], ['exp' => -1], ['exp' => (string) (self::NOW + 1)],
            ['exp' => self::NOW + 3541], ['exp' => self::NOW + 1.5], ['exp' => null],
            ['iat' => self::NOW + 1], ['iat' => -1], ['iat' => (string) self::NOW], ['iat' => null],
            ['nbf' => self::NOW + 1], ['nbf' => -1], ['nbf' => (string) self::NOW], ['nbf' => self::NOW - 0.5],
            ['nbf' => null], ['nbf' => []],
        ] as $claims) {
            $this->assertFalse($v->verifies($this->token(claims: $claims), self::NOW));
        }

        foreach (['iat', 'exp', 'iss', 'aud', 'type'] as $missing) {
            $claims = $this->claims();
            unset($claims[$missing]);
            $this->assertFalse($v->verifies($this->signRaw('{"alg":"RS256","kid":"old-key"}', json_encode($claims, JSON_THROW_ON_ERROR)), self::NOW));
        }
        $this->assertFalse($v->verifies($this->token(), -1));
        $short = new CloudflareAccessAssertion(self::ISSUER, self::AUDIENCE, ['old-key' => self::$firstPem], 60);
        $this->assertTrue($short->verifies($this->token(claims: ['iat' => self::NOW - 1, 'exp' => self::NOW + 59]), self::NOW));
        $this->assertFalse($short->verifies($this->token(claims: ['iat' => self::NOW - 1, 'exp' => self::NOW + 60]), self::NOW));
    }

    public function test_it_denies_malformed_or_duplicate_top_level_json_including_escaped_equivalent_names(): void
    {
        $v = $this->verifier();
        $validHeader = '{"alg":"RS256","kid":"old-key"}';
        $validClaims = json_encode($this->claims(), JSON_THROW_ON_ERROR);
        foreach ([
            '{"alg":"none","alg":"RS256","kid":"old-key"}',
            '{"al\u0067":"RS256","alg":"RS256","kid":"old-key"}',
            '{"alg":"RS256","kid":"missing","kid":"old-key"}',
            '{"alg":"RS256","kid":"old-key","k\u0069d":"old-key"}',
            '["RS256","old-key"]', '{"alg":', $validHeader.' trailing',
            str_repeat(' ', 1025).$validHeader,
        ] as $header) {
            $this->assertFalse($v->verifies($this->signRaw($header, $validClaims), self::NOW));
        }

        foreach ([
            '{"exp":1,'.substr($validClaims, 1),
            '{"e\u0078p":1,'.substr($validClaims, 1),
            '{"iss":"wrong",'.substr($validClaims, 1),
            '{"aud":[],'.substr($validClaims, 1),
            '{"type":"org",'.substr($validClaims, 1),
            '{"ty\u0070e":"org",'.substr($validClaims, 1),
            '{"unrelated":1,"unrelated":2,'.substr($validClaims, 1),
            '{"unknown":1,"unknow\u006e":2,'.substr($validClaims, 1),
            '{"exp":9223372036854775808,'.substr($validClaims, 1),
            '"not-object"', '[]', '{"exp":', $validClaims.' trailing',
            '{"x":"'.chr(255).'",'.substr($validClaims, 1),
            '{"x":'.str_repeat('[', 17).'0'.str_repeat(']', 17).','.substr($validClaims, 1),
            str_repeat(' ', 12289).$validClaims,
        ] as $claims) {
            $this->assertFalse($v->verifies($this->signRaw($validHeader, $claims), self::NOW));
        }
    }

    public function test_configuration_rejects_untrusted_key_sources_bad_key_types_sizes_and_unbounded_settings(): void
    {
        $weak = self::publicPem(self::key(1024));
        $ec = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, $ec);
        $ecPem = self::publicPem($ec);
        $many = [];
        for ($i = 0; $i < 9; $i++) {
            $many['key-'.$i] = self::$firstPem;
        }
        foreach ([
            ['https://untrusted.invalid', self::AUDIENCE, ['old-key' => self::$firstPem], 3600],
            [self::ISSUER.'/', self::AUDIENCE, ['old-key' => self::$firstPem], 3600],
            ['https://synthetic-team.cloudflareaccess.com@untrusted.invalid', self::AUDIENCE, ['old-key' => self::$firstPem], 3600],
            [self::ISSUER, 'short', ['old-key' => self::$firstPem], 3600],
            [self::ISSUER, self::AUDIENCE, [], 3600],
            [self::ISSUER, self::AUDIENCE, $many, 3600],
            [self::ISSUER, self::AUDIENCE, ['old-key' => self::$firstPem], 59],
            [self::ISSUER, self::AUDIENCE, ['old-key' => self::$firstPem], 86401],
            [self::ISSUER, self::AUDIENCE, ['bad key' => self::$firstPem], 3600],
            [self::ISSUER, self::AUDIENCE, ['old-key' => 'file:///untrusted/key.pem'], 3600],
            [self::ISSUER, self::AUDIENCE, ['old-key' => "-----BEGIN PUBLIC KEY-----\nAAAA\n-----END PUBLIC KEY-----\n"], 3600],
            [self::ISSUER, self::AUDIENCE, ['old-key' => "-----BEGIN PRIVATE KEY-----\nAAAA\n-----END PRIVATE KEY-----\n"], 3600],
            [self::ISSUER, self::AUDIENCE, ['old-key' => $weak], 3600],
            [self::ISSUER, self::AUDIENCE, ['old-key' => $ecPem], 3600],
            [self::ISSUER, self::AUDIENCE, ['old-key' => 123], 3600],
            [self::ISSUER, self::AUDIENCE, ['old-key' => str_repeat('x', 8193)], 3600],
        ] as [$issuer, $audience, $keys, $lifetime]) {
            try {
                new CloudflareAccessAssertion($issuer, $audience, $keys, $lifetime);
                self::fail('Invalid Access configuration was accepted.');
            } catch (InvalidArgumentException $e) {
                $this->assertContains($e->getMessage(), ['Invalid Access verification configuration.', 'Invalid Access verification key.']);
            }
        }
    }

    private function verifier(): CloudflareAccessAssertion
    {
        return new CloudflareAccessAssertion(self::ISSUER, self::AUDIENCE, ['old-key' => self::$firstPem]);
    }

    /** @return array<string, mixed> */
    private function claims(): array
    {
        return ['iss' => self::ISSUER, 'aud' => [self::AUDIENCE], 'type' => 'app', 'iat' => self::NOW - 60, 'exp' => self::NOW + 60];
    }

    /** @param array<string, mixed> $header
     * @param  array<string, mixed>  $claims
     */
    private function token(array $header = [], array $claims = [], ?OpenSSLAsymmetricKey $key = null): string
    {
        return $this->signRaw(
            json_encode(array_replace(['alg' => 'RS256', 'kid' => 'old-key', 'typ' => 'JWT'], $header), JSON_THROW_ON_ERROR),
            json_encode(array_replace($this->claims(), $claims), JSON_THROW_ON_ERROR),
            $key,
        );
    }

    private function signRaw(string $header, string $claims, ?OpenSSLAsymmetricKey $key = null): string
    {
        $unsigned = self::b64($header).'.'.self::b64($claims);
        self::assertTrue(openssl_sign($unsigned, $signature, $key ?? self::$first, OPENSSL_ALGO_SHA256));

        return $unsigned.'.'.self::b64($signature);
    }

    private static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function key(int $bits): OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => $bits]);
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, $key);

        return $key;
    }

    private static function publicPem(OpenSSLAsymmetricKey $key): string
    {
        $details = openssl_pkey_get_details($key);
        self::assertIsArray($details);

        return $details['key'];
    }
}
