<?php

namespace Modules\Integrations\Services\HubSpot;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class HubSpotOAuth
{
    public const string CALLBACK = '/integrations/connections/hubspot/callback';

    private const string COMPANY_READ = 'crm.objects.companies.read';

    private const string TOKEN = 'https://api.hubspot.com/oauth/2026-09/token';

    public function configured(): bool
    {
        $callback = parse_url($this->config('redirect_uri'));
        $origin = parse_url((string) config('app.url'));
        if (! is_array($callback) || ! is_array($origin)) {
            return false;
        }

        return $this->config('client_id') !== '' && $this->config('client_secret') !== ''
            && ($callback['scheme'] ?? '') === 'https' && ($origin['scheme'] ?? '') === 'https'
            && isset($callback['host']) && $callback['host'] === ($origin['host'] ?? null)
            && ($callback['port'] ?? 443) === ($origin['port'] ?? 443)
            && ($callback['path'] ?? '') === self::CALLBACK
            && array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($callback)) === [];
    }

    public function companyPreviewEnabled(): bool
    {
        return config('integrations-hubspot.company_preview_enabled') === true && $this->configured();
    }

    public function authorizationUrl(string $state, bool $companyRead = false): string
    {
        return 'https://app.hubspot.com/oauth/authorize?'.http_build_query([
            'client_id' => $this->config('client_id'),
            'redirect_uri' => $this->config('redirect_uri'),
            'scope' => $companyRead ? 'oauth '.self::COMPANY_READ : 'oauth',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchange(#[\SensitiveParameter] string $code, bool $companyRead = false): ?HubSpotGrant
    {
        try {
            $reply = Http::asForm()->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(7)
                ->post(self::TOKEN, [
                    'grant_type' => 'authorization_code',
                    'client_id' => $this->config('client_id'),
                    'client_secret' => $this->config('client_secret'),
                    'redirect_uri' => $this->config('redirect_uri'),
                    'code' => $code,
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
        $scope = $reply->json('scopes');
        $type = $reply->json('token_type');
        $portalId = $reply->json('hub_id');
        if (! $this->token($token) || ! $this->token($refresh)
            || ! is_int($expires) || $expires < 1 || $expires > 86400
            || ! is_int($portalId) || $portalId < 1
            || ! is_string($type) || strcasecmp($type, 'Bearer') !== 0
            || ! $this->expectedScopes($scope, $companyRead)) {
            return null;
        }

        return new HubSpotGrant($token, $refresh, $expires, $portalId);
    }

    /** @return array{subject: string, label: string}|null */
    public function identify(#[\SensitiveParameter] HubSpotGrant $grant, bool $companyRead = false): ?array
    {
        try {
            $reply = Http::asForm()->acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(7)
                ->post(self::TOKEN.'/introspect', [
                    'client_id' => $this->config('client_id'),
                    'client_secret' => $this->config('client_secret'),
                    'token_type_hint' => 'access_token',
                    'token' => $grant->accessToken,
                ]);
        } catch (ConnectionException) {
            return null;
        }
        if (! $reply->successful() || $reply->json('active') !== true
            || $reply->json('hub_id') !== $grant->portalId
            || $reply->json('client_id') !== $this->config('client_id')
            || $reply->json('token_use') !== 'access_token'
            || ! $this->expectedScopes($reply->json('scopes'), $companyRead)) {
            return null;
        }

        // Identify the installed account rather than expose the installer's email.
        return ['subject' => (string) $grant->portalId, 'label' => 'HubSpot #'.$grant->portalId];
    }

    private function expectedScopes(mixed $scopes, bool $companyRead): bool
    {
        if (! is_array($scopes) || ! array_is_list($scopes)) {
            return false;
        }
        foreach ($scopes as $scope) {
            if (! is_string($scope)) {
                return false;
            }
        }
        sort($scopes, SORT_STRING);

        return $scopes === ($companyRead ? [self::COMPANY_READ, 'oauth'] : ['oauth']);
    }

    /** @phpstan-assert-if-true string $token */
    private function token(mixed $token): bool
    {
        return is_string($token) && preg_match('/\A[!-~]{1,4096}\z/', $token) === 1;
    }

    private function config(string $key): string
    {
        $value = config('integrations-hubspot.'.$key);

        return is_string($value) ? trim($value) : '';
    }
}
