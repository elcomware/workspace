<?php

namespace Modules\Integrations\Services\Google;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class PersonalGoogleCalendarOAuth
{
    public const string CALENDAR_SCOPE = 'https://www.googleapis.com/auth/calendar.app.created';

    public const string CALLBACK = '/integrations/connections/google-calendar/callback';

    public const string ISSUER = 'https://accounts.google.com';

    public function configured(): bool
    {
        $callback = parse_url($this->config('redirect_uri'));
        $origin = parse_url((string) config('app.url'));
        if (! is_array($callback) || ! is_array($origin)) {
            return false;
        }

        return $this->config('client_id') !== ''
            && $this->config('client_id') !== trim((string) config('integrations-google.client_id')) && $this->config('client_secret') !== ''
            && ($callback['scheme'] ?? '') === 'https' && ($origin['scheme'] ?? '') === 'https'
            && isset($callback['host']) && $callback['host'] === ($origin['host'] ?? null)
            && ($callback['port'] ?? 443) === ($origin['port'] ?? 443)
            && ($callback['path'] ?? '') === self::CALLBACK
            && array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($callback)) === [];
    }

    /** A deployment-local identifier, not a client credential or bearer token.
     * @phpstan-impure
     */
    public function clientBinding(): ?string
    {
        $key = config('app.key');
        if (! $this->configured() || ! is_string($key) || $key === '') {
            return null;
        }

        return hash_hmac('sha256', json_encode([
            'personal-google-calendar-consent:v1', self::ISSUER, self::CALENDAR_SCOPE,
            $this->config('client_id'), $this->config('client_secret'), $this->config('redirect_uri'),
        ], JSON_THROW_ON_ERROR), $key);
    }

    public function authorizationUrl(string $state, string $challenge): string
    {
        return self::ISSUER.'/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $this->config('client_id'),
            'redirect_uri' => $this->config('redirect_uri'),
            'response_type' => 'code',
            'scope' => 'openid email '.self::CALENDAR_SCOPE,
            'access_type' => 'offline',
            'prompt' => 'select_account consent',
            'state' => $state,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchange(#[\SensitiveParameter] string $code, #[\SensitiveParameter] string $verifier): ?PersonalGoogleCalendarGrant
    {
        try {
            $reply = Http::asForm()->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(7)
                ->post('https://oauth2.googleapis.com/token', [
                    'grant_type' => 'authorization_code',
                    'client_id' => $this->config('client_id'),
                    'client_secret' => $this->config('client_secret'),
                    'redirect_uri' => $this->config('redirect_uri'),
                    'code' => $code,
                    'code_verifier' => $verifier,
                ]);
        } catch (ConnectionException) {
            return null;
        }
        if (! $reply->successful()) {
            return null;
        }
        $token = $reply->json('access_token');
        $refresh = $reply->json('refresh_token');
        $expires = $reply->json('expires_in');
        $scope = $reply->json('scope');
        $type = $reply->json('token_type');
        $scopes = is_string($scope) ? preg_split('/\s+/', trim($scope)) ?: [] : [];
        $allowed = ['openid', 'email', 'https://www.googleapis.com/auth/userinfo.email', self::CALENDAR_SCOPE];
        if (! $this->token($token) || ($refresh !== null && ! $this->token($refresh))
            || ! is_int($expires) || $expires < 1 || $expires > 86400
            || ! is_string($type) || strcasecmp($type, 'Bearer') !== 0
            || ! in_array(self::CALENDAR_SCOPE, $scopes, true) || ! in_array('openid', $scopes, true)
            || (! in_array('email', $scopes, true) && ! in_array('https://www.googleapis.com/auth/userinfo.email', $scopes, true))
            || array_diff($scopes, $allowed) !== []) {
            return null;
        }

        return new PersonalGoogleCalendarGrant($token, $refresh, $expires);
    }

    /** @phpstan-impure */
    public function refresh(
        #[\SensitiveParameter] string $refreshToken,
        #[\SensitiveParameter] string $grantClientBinding,
    ): ?PersonalGoogleCalendarGrant {
        $binding = $this->clientBinding();
        if ($binding === null || ! hash_equals($binding, $grantClientBinding) || ! $this->validToken($refreshToken)) {
            return null;
        }

        try {
            $reply = Http::asForm()->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(7)
                ->post('https://oauth2.googleapis.com/token', [
                    'grant_type' => 'refresh_token',
                    'client_id' => $this->config('client_id'),
                    'client_secret' => $this->config('client_secret'),
                    'refresh_token' => $refreshToken,
                ]);
        } catch (ConnectionException) {
            return null;
        }
        if (! $reply->successful() || $this->clientBinding() !== $binding) {
            return null;
        }
        $access = $reply->json('access_token');
        $rotated = $reply->json('refresh_token');
        $expires = $reply->json('expires_in');
        $type = $reply->json('token_type');
        $scope = $reply->json('scope');
        $scopes = is_string($scope) ? (preg_split('/\s+/', trim($scope)) ?: []) : [];
        if (! $this->token($access) || ($rotated !== null && ! $this->token($rotated))
            || ! is_int($expires) || $expires < 1 || $expires > 86400
            || ! is_string($type) || strcasecmp($type, 'Bearer') !== 0
            || ($scope !== null && (! is_string($scope) || ! in_array(self::CALENDAR_SCOPE, $scopes, true)
                || array_diff($scopes, ['openid', 'email', 'https://www.googleapis.com/auth/userinfo.email', self::CALENDAR_SCOPE]) !== []))) {
            return null;
        }

        return new PersonalGoogleCalendarGrant($access, $rotated, $expires);
    }

    /** @return array{subject: string, email: string}|null */
    public function identify(#[\SensitiveParameter] PersonalGoogleCalendarGrant $grant): ?array
    {
        try {
            $reply = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(7)
                ->withToken($grant->accessToken)->get('https://openidconnect.googleapis.com/v1/userinfo');
        } catch (ConnectionException) {
            return null;
        }
        if (! $reply->successful()) {
            return null;
        }
        $subject = $reply->json('sub');
        $email = $reply->json('email');
        if (! is_string($subject) || preg_match('/\A[!-~]{1,255}\z/', $subject) !== 1
            || ! is_string($email) || strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || $reply->json('email_verified') !== true) {
            return null;
        }

        return ['subject' => $subject, 'email' => $email];
    }

    /** @phpstan-assert-if-true string $token */
    private function token(mixed $token): bool
    {
        return is_string($token) && $this->validToken($token);
    }

    private function validToken(string $token): bool
    {
        return preg_match('/\A[!-~]{1,4096}\z/', $token) === 1;
    }

    private function config(string $key): string
    {
        $value = config('integrations-google-calendar.'.$key);

        return is_string($value) ? trim($value) : '';
    }
}
