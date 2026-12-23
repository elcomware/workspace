<?php

namespace App\Console\Commands;

use App\Support\WorkspaceIngressPolicy;
use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Predis\Client;

class ProductionPreflight extends Command
{
    protected $signature = 'workspace:production-preflight
        {--origin= : Expected canonical HTTPS public origin}
        {--topology= : Declared ingress topology; direct or qualified normalized tunnel}';

    protected $description = 'Check effective Workspace production configuration without network calls';

    public function handle(): int
    {
        $origin = $this->option('origin');
        $cipher = config('app.cipher');
        $key = config('app.key');
        $key = is_string($key) && str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        $sender = config('mail.from.address');
        $relay = config('mail.mailers.smtp.host');
        $redisClient = config('database.redis.client');
        $topology = $this->option('topology');
        $topologyLabel = $topology === 'tunnel' ? 'Normalized tunnel transport declared' : 'Direct HTTPS topology declared';

        $checks = [
            'Production environment and debug disabled' => $this->laravel->environment('production') && config('app.env') === 'production' && config('app.debug') === false,
            'Exact canonical HTTPS application origin' => is_string($origin) && $this->validOrigin($origin) && config('app.url') === $origin,
            'Valid application encryption key' => is_string($key) && is_string($cipher) && Encrypter::supported($key, $cipher),
            'Explicit encrypted secure session settings' => config('session.secure') === true
                && config('session.http_only') === true
                && config('session.same_site') === 'lax'
                && config('session.encrypt') === true
                && config('session.domain') === null
                && config('session.path') === '/',
            'Database session driver supports account revocation' => config('session.driver') === 'database',
            'Public registration and web organization creation disabled' => config('workspace.public_registration') === false
                && config('workspace.web_organization_creation') === false,
            $topologyLabel => WorkspaceIngressPolicy::configured($topology),
            'No trusted application proxies configured' => in_array(config('trustedproxy.proxies'), [null, []], true),
            'PostgreSQL connection selected' => config('database.default') === 'pgsql',
            'Redis queue and cache selected' => config('queue.default') === 'redis'
                && config('cache.default') === 'redis'
                && ($redisClient === 'phpredis' && extension_loaded('redis') || $redisClient === 'predis' && class_exists(Client::class)),
            'Separate Workspace private and public media bindings' => config('filesystems.disks.local.driver') === 'local'
                && config('filesystems.disks.local.root') === storage_path('app/private')
                && config('filesystems.disks.public.driver') === 'local'
                && config('filesystems.disks.public.root') === storage_path('app/public')
                && is_string($origin) && config('filesystems.disks.public.url') === $origin.'/storage',
            'SMTP transport and sender configured' => config('mail.default') === 'smtp'
                && ((is_string($relay) && trim($relay) !== '') || (is_string(config('mail.mailers.smtp.url')) && config('mail.mailers.smtp.url') !== ''))
                && is_string($sender) && filter_var($sender, FILTER_VALIDATE_EMAIL) !== false,
        ];

        foreach ($checks as $label => $passed) {
            $this->line(($passed ? 'PASS: ' : 'FAIL: ').$label);
        }

        if ($this->option('topology') === 'cloudflare-tunnel' || config('workspace.ingress_topology') === 'cloudflare-tunnel') {
            $this->warn('Cloudflare Tunnel is not activated; isolated connector and client identity verification are required.');
        }

        if ($topology === 'tunnel') {
            $this->warn('Normalized tunnel configuration is not host verification; qualify the private connector and origin boundary separately.');
        }

        $this->newLine();
        $this->warn('HOST GATES (not verified by this command)');
        $this->line('TLS and request scheme, matching public origin, trusted ingress/host policy and Secure session cookie over HTTPS.');
        $this->line('Expected config/route cache, /up and closed registration; stable recoverable original app key.');
        $this->line('PostgreSQL and Redis private connectivity/TLS/access, named queue supervision and failed-job alerts.');
        $this->line('Real SMTP delivery, media permissions and backup/restore, password reputation response and bearer URL log redaction.');
        $this->line('Scheduler supervision only if tasks are configured.');
        $this->line('See DEPLOYMENT.md.');

        if (in_array(false, $checks, true)) {
            $this->error('Effective configuration failed. No deployment was attempted.');

            return self::FAILURE;
        }

        $this->info('Effective configuration passed; the deployment itself is not verified.');

        return self::SUCCESS;
    }

    private function validOrigin(string $origin): bool
    {
        // A DNS name (not localhost/IP), HTTPS, optional explicit valid port, no credentials/path/query/fragment.
        if (preg_match('~\Ahttps://[a-z0-9.-]+\.[a-z][a-z0-9-]*(?::[1-9][0-9]{0,4})?\z~D', $origin) !== 1) {
            return false;
        }

        $host = parse_url($origin, PHP_URL_HOST);
        $port = parse_url($origin, PHP_URL_PORT);

        return is_string($host) && ! str_ends_with($host, '.localhost')
            && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false
            && filter_var($host, FILTER_VALIDATE_IP) === false
            && ($port === null || is_int($port) && $port !== 443);
    }
}
