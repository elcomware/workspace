<?php

namespace Modules\Integrations\Services\GitHub;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * @phpstan-type Binding array{app_id:int,installation_id:int,account_id:int,repository_id:int,workflow_id:int,owner:string,repository:string}
 * @phpstan-type Result array{state:'not_configured'|'unavailable'|'no_run'|'running'|'passed'|'failed',runUrl:?string}
 */
final class GitHubCi
{
    /** @return Binding|null */
    public function binding(int $organizationId): ?array
    {
        $keyFile = $this->keyFile();
        $bindings = config('integrations-github-ci.bindings');
        if (config('integrations-github-ci.enabled') !== true
            || $keyFile === null || ! is_array($bindings)) {
            return null;
        }
        $entry = $this->normalizeBinding($bindings[$organizationId] ?? null);
        if ($entry === null) {
            return null;
        }
        // A repository is provisioned to exactly one Workspace organization.
        foreach ($bindings as $org => $other) {
            if ($org !== $organizationId && is_array($other) && ($other['repository_id'] ?? null) === $entry['repository_id']) {
                return null;
            }
        }

        return $entry;
    }

    /** @return Binding|null */
    private function normalizeBinding(mixed $entry): ?array
    {
        if (! is_array($entry)) {
            return null;
        }
        $app = $entry['app_id'] ?? null;
        $installation = $entry['installation_id'] ?? null;
        $account = $entry['account_id'] ?? null;
        $repo = $entry['repository_id'] ?? null;
        $workflow = $entry['workflow_id'] ?? null;
        $owner = $entry['owner'] ?? null;
        $name = $entry['repository'] ?? null;
        if (! is_int($app) || $app < 1 || ! is_int($installation) || $installation < 1
            || ! is_int($account) || $account < 1 || ! is_int($repo) || $repo < 1 || ! is_int($workflow) || $workflow < 1
            || ! is_string($owner) || ! preg_match('/\A[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})\z/', $owner)
            || ! is_string($name) || ! preg_match('/\A[A-Za-z0-9_-][A-Za-z0-9_.-]{0,99}\z/', $name)) {
            return null;
        }

        return ['app_id' => $app, 'installation_id' => $installation, 'account_id' => $account,
            'repository_id' => $repo, 'workflow_id' => $workflow, 'owner' => $owner, 'repository' => $name];
    }

    /**
     * @param  Binding  $binding
     * @param  \Closure(): bool  $stillAuthorized
     * @return Result
     */
    public function inspect(array $binding, string $sha, \Closure $stillAuthorized): array
    {
        $unavailable = ['state' => 'unavailable', 'runUrl' => null];
        $jwt = $this->appAssertion($binding['app_id']);
        if ($jwt === null) {
            return $unavailable;
        }

        try {
            $path = '/app/installations/'.$binding['installation_id'];
            $app = $this->api($jwt);
            $installation = $app->get($path);
            $account = $installation->json('account');
            if (! $installation->successful() || ! is_array($account)
                || $installation->json('id') !== $binding['installation_id']
                || $installation->json('app_id') !== $binding['app_id']
                || $installation->json('target_id') !== $binding['account_id']
                || $installation->json('target_type') !== 'Organization'
                || $installation->json('repository_selection') !== 'selected'
                || ! is_array($installation->json()) || ! array_key_exists('suspended_at', $installation->json())
                || $installation->json('suspended_at') !== null
                || ($account['id'] ?? null) !== $binding['account_id'] || ($account['type'] ?? null) !== 'Organization'
                || ! self::sameName($account['login'] ?? null, $binding['owner'])
                || ! self::currentAuthority($stillAuthorized)) {
                return $unavailable;
            }

            $grant = $app->post($path.'/access_tokens', [
                'repository_ids' => [$binding['repository_id']],
                'permissions' => ['actions' => 'read'],
            ]);
            $token = $grant->json('token');
            $expiry = $grant->json('expires_at');
            $permissions = $grant->json('permissions');
            if ($grant->status() !== 201 || ! is_string($token) || ! preg_match('/\A[A-Za-z0-9_-]{1,1024}\z/', $token)
                || ! is_string($expiry) || ! preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})\z/', $expiry)
                || strtotime($expiry) <= now()->getTimestamp() || ! is_array($permissions)
                || ($permissions['actions'] ?? null) !== 'read'
                || array_diff_key($permissions, ['actions' => true, 'metadata' => true]) !== []
                || (array_key_exists('metadata', $permissions) && $permissions['metadata'] !== 'read')
                || ! self::currentAuthority($stillAuthorized)) {
                return $unavailable;
            }
            $repo = '/repos/'.$binding['owner'].'/'.$binding['repository'];
            $api = $this->api($token);
            $identity = $api->get($repo);
            if (! $identity->successful() || $identity->json('id') !== $binding['repository_id']
                || $identity->json('owner.id') !== $binding['account_id']
                || ! self::sameName($identity->json('owner.login'), $binding['owner'])
                || ! self::sameName($identity->json('name'), $binding['repository'])
                || ! self::currentAuthority($stillAuthorized)) {
                return $unavailable;
            }
            $runs = $api->get($repo.'/actions/workflows/'.$binding['workflow_id'].'/runs', [
                'head_sha' => $sha, 'per_page' => 100,
            ]);
            if (! $runs->successful() || ! self::currentAuthority($stillAuthorized)) {
                return $unavailable;
            }

            return $this->latest($binding, $sha, $runs->json('total_count'), $runs->json('workflow_runs'));
        } catch (ConnectionException) {
            return $unavailable;
        }
    }

    /**
     * @param  Binding  $binding
     * @return Result
     */
    private function latest(array $binding, string $sha, mixed $count, mixed $runs): array
    {
        $unavailable = ['state' => 'unavailable', 'runUrl' => null];
        if (! is_int($count) || $count < 0 || $count > 100 || ! is_array($runs) || ! array_is_list($runs) || count($runs) !== $count) {
            return $unavailable;
        }
        if ($runs === []) {
            return ['state' => 'no_run', 'runUrl' => null];
        }

        $latest = null;
        $seen = [];
        foreach ($runs as $run) {
            if (! is_array($run) || ! is_int($run['id'] ?? null) || $run['id'] < 1
                || ! is_int($run['run_number'] ?? null) || $run['run_number'] < 1
                || ! is_int($run['run_attempt'] ?? null) || $run['run_attempt'] < 1
                || ($run['workflow_id'] ?? null) !== $binding['workflow_id']
                || ($run['head_sha'] ?? null) !== $sha
                || ! is_array($run['repository'] ?? null) || ($run['repository']['id'] ?? null) !== $binding['repository_id']) {
                return $unavailable;
            }
            $revision = $run['run_number'].':'.$run['run_attempt'];
            if (isset($seen[$revision])) {
                return $unavailable;
            }
            $seen[$revision] = true;
            if ($latest === null || [$run['run_number'], $run['run_attempt']] > [$latest['run_number'], $latest['run_attempt']]) {
                $latest = $run;
            }
        }
        $status = $latest['status'] ?? null;
        $conclusion = $latest['conclusion'] ?? null;
        $state = match (true) {
            in_array($status, ['queued', 'in_progress', 'waiting', 'requested', 'pending'], true) && $conclusion === null => 'running',
            $status === 'completed' && $conclusion === 'success' => 'passed',
            $status === 'completed' && in_array($conclusion, ['failure', 'cancelled', 'timed_out', 'action_required', 'startup_failure', 'stale', 'skipped', 'neutral'], true) => 'failed',
            default => 'unavailable',
        };

        return $state === 'unavailable' ? $unavailable : [
            'state' => $state,
            'runUrl' => 'https://github.com/'.$binding['owner'].'/'.$binding['repository'].'/actions/runs/'.$latest['id'],
        ];
    }

    /**
     * @param  \Closure():bool  $check
     *
     * @phpstan-impure Reads current persisted permissions through the callback.
     */
    private static function currentAuthority(\Closure $check): bool
    {
        // Authorization is a fresh read after each provider response.
        return $check();
    }

    private function api(string $token): PendingRequest
    {
        return Http::baseUrl('https://api.github.com')->accept('application/vnd.github+json')
            ->withHeaders(['X-GitHub-Api-Version' => '2026-03-10'])
            ->withToken($token)->withoutRedirecting()->connectTimeout(2)->timeout(4);
    }

    private static function sameName(mixed $value, string $expected): bool
    {
        return is_string($value) && strcasecmp($value, $expected) === 0;
    }

    private function appAssertion(int $appId): ?string
    {
        $file = $this->keyFile();
        if ($file === null || ! function_exists('openssl_pkey_get_private')) {
            return null;
        }
        $pem = @file_get_contents($file, length: 32769);
        if ($pem === false || $pem === '' || strlen($pem) > 32768) {
            return null;
        }
        $key = openssl_pkey_get_private($pem);
        if ($key === false) {
            return null;
        }
        $details = openssl_pkey_get_details($key);
        if ($details === false || $details['type'] !== OPENSSL_KEYTYPE_RSA || $details['bits'] < 2048) {
            return null;
        }
        $now = now()->getTimestamp();
        $input = self::base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR)).'.'
            .self::base64Url(json_encode(['iat' => $now - 60, 'exp' => $now + 480, 'iss' => (string) $appId], JSON_THROW_ON_ERROR));
        if (! openssl_sign($input, $signature, $key, OPENSSL_ALGO_SHA256)) {
            return null;
        }

        return $input.'.'.self::base64Url($signature);
    }

    private function keyFile(): ?string
    {
        $path = config('integrations-github-ci.private_key_file');

        // Only an operator's absolute mounted secret path, never a URL or inline key.
        return is_string($path) && str_starts_with($path, '/') && ! str_contains($path, "\0")
            && is_file($path) && is_readable($path) ? $path : null;
    }

    private static function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
