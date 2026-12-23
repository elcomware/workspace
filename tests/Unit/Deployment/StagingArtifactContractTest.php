<?php

use Illuminate\Support\Arr;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;

it('verifies the exact immutable archive and manifest without accepting arbitrary checksum paths', function (): void {
    if (PHP_OS_FAMILY !== 'Linux') {
        $this->markTestSkipped('Staging contract targets Linux.');
    }
    $root = dirname(__DIR__, 3);
    $script = $root.'/deploy/staging/bin/check-release-archive';
    $dir = sys_get_temp_dir().'/workspace-artifact-'.bin2hex(random_bytes(12));
    mkdir($dir, 0700);
    $sha = str_repeat('a', 40);
    $archive = $dir.'/release.tar.gz';
    $manifest = $dir.'/build-manifest.txt';
    $sums = $dir.'/SHA256SUMS';
    $run = fn (string $commit = '') => (new Process(['bash', $script, $commit === '' ? $sha : $commit, $dir]))->run();
    try {
        file_put_contents($archive, 'synthetic archive fixture');
        file_put_contents($manifest, "commit={$sha}\ntree=".str_repeat('b', 40)."\n");
        $archiveHash = hash_file('sha256', $archive);
        $manifestHash = hash_file('sha256', $manifest);
        $valid = "{$archiveHash}  release.tar.gz\n{$manifestHash}  build-manifest.txt\n";
        file_put_contents($sums, $valid);
        $process = new Process(['bash', $script, $sha, $dir]);
        expect($process->run())->toBe(0)
            ->and(trim($process->getOutput()))->toBe($archiveHash)
            ->and($run(str_repeat('c', 40)))->not->toBe(0);
        file_put_contents($archive, 'changed fixture');
        expect($run())->not->toBe(0);
        file_put_contents($archive, 'synthetic archive fixture');
        file_put_contents($sums, $valid."{$manifestHash}  /etc/passwd\n");
        expect($run())->not->toBe(0);
        file_put_contents($sums, $valid);
        file_put_contents($manifest, "commit={$sha}\ntree=".str_repeat('c', 40)."\n");
        expect($run())->not->toBe(0);
        file_put_contents($manifest, "commit={$sha}\ntree=".str_repeat('b', 40)."\n");
        unlink($archive);
        symlink($manifest, $archive);
        expect($run())->not->toBe(0);
    } finally {
        foreach ([$archive, $manifest, $sums] as $file) {
            if (is_file($file) || is_link($file)) {
                unlink($file);
            }
        }
        rmdir($dir);
    }
});

it('refuses public ingress and never relaxes the staging smoke transport', function (): void {
    if (PHP_OS_FAMILY !== 'Linux') {
        $this->markTestSkipped('Staging contract targets Linux.');
    }
    $root = dirname(__DIR__, 3);
    $script = $root.'/deploy/staging/bin/smoke-http';
    $dir = sys_get_temp_dir().'/workspace-smoke-'.bin2hex(random_bytes(12));
    mkdir($dir, 0700);
    $ca = $dir.'/ca.pem';
    $stub = $dir.'/curl';
    $log = $dir.'/requests';
    $sha = str_repeat('a', 40);
    try {
        file_put_contents($ca, 'test-only fake CA marker');
        file_put_contents($stub, <<<'BASH'
#!/usr/bin/env bash
set -euo pipefail
[[ ! -v SSLKEYLOGFILE && ! -v CURL_CA_BUNDLE ]]
printf '%s\n' "$*" >> "$SMOKE_TEST_LOG"
[[ " $* " == *" --noproxy * "* && " $* " == *" --cacert "* && " $* " == *" --resolve staging.test:443:127.0.0.1 "* ]]
[[ " $* " != *" -k "* && " $* " != *" --insecure "* && " $* " != *" --location "* ]]
case "${*: -1}" in
    */register|*/unexpected-synthetic-script.php) printf 404;;
    */.env) printf 403;;
    *) if [[ " $* " == *" Host: synthetic-unexpected.invalid "* ]]; then printf 421; else printf 200; fi;;
esac
BASH
        );
        chmod($stub, 0700);
        $env = ['PATH' => $dir.':'.getenv('PATH'), 'SMOKE_TEST_LOG' => $log, 'WORKSPACE_STAGING_GUARD' => 'staging-only', 'SSLKEYLOGFILE' => $dir.'/not-written', 'CURL_CA_BUNDLE' => 'not-used'];
        $process = new Process(['bash', $script, 'staging.test', '203.0.113.8', $ca, $sha], env: $env);
        expect($process->run())->not->toBe(0)->and(file_exists($log))->toBeFalse();
        $process = new Process(['bash', $script, 'staging.test', '127.0.0.1', $ca, $sha], env: $env);
        expect($process->run())->toBe(0)->and($process->getOutput())->toContain('PASS /up 421')
            ->and(count(file($log, FILE_IGNORE_NEW_LINES)))->toBe(10)->and(file_exists($dir.'/not-written'))->toBeFalse();
    } finally {
        foreach ([$ca, $stub, $log] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        rmdir($dir);
    }
});

it('separates the container fastcgi socket from data-network peers and pins both archives', function (): void {
    $root = dirname(__DIR__, 3).'/deploy/staging/container';
    $compose = Yaml::parseFile($root.'/compose.yaml');
    $services = $compose['services'];
    $socket = static fn (array $service): array => array_values(array_filter($service['volumes'], static fn ($mount) => is_array($mount) && ($mount['target'] ?? null) === '/run/workspace-fpm'));
    $web = $socket($services['web']);
    $edge = $socket($services['edge']);
    expect($services['web']['networks'])->toBe(['services'])
        ->and($services['edge']['networks'])->toBe(['edge'])
        ->and($socket($services['worker']))->toBe([])
        ->and($socket($services['mail']))->toBe([])
        ->and($web)->toHaveCount(1)->and($edge)->toHaveCount(1)
        ->and($web[0]['source'])->toBe($edge[0]['source'])
        ->and($web[0]['bind']['create_host_path'])->toBeFalse()
        ->and($edge[0]['bind']['create_host_path'])->toBeFalse()
        ->and($edge[0]['read_only'])->toBeTrue()
        ->and($services['edge']['group_add'])->toContain('10001')
        ->and(file_get_contents($root.'/php-fpm.conf'))->toContain('listen = /run/workspace-fpm/fpm.sock', 'listen.mode = 0660')
        ->not->toContain('listen = 9000');
    foreach (['Dockerfile.runtime', 'Dockerfile.edge'] as $file) {
        expect(file_get_contents($root.'/'.$file))->toContain('ARG RELEASE_SHA256', 'sha256sum -c -', 'org.elcomware.workspace.archive-sha256');
    }
});

it('keeps the container scheduler opt-in and on the same isolated runtime as its workers', function (): void {
    $root = dirname(__DIR__, 3).'/deploy/staging';
    $services = Yaml::parseFile($root.'/container/compose.yaml')['services'];
    $scheduler = $services['scheduler'];
    expect($scheduler['profiles'])->toBe(['scheduler'])
        ->and($scheduler['container_name'])->toBe('workspace-staging-scheduler')
        ->and($scheduler['command'])->toBe(['php', 'artisan', 'schedule:work', '--no-interaction'])
        ->and(array_key_exists('ports', $scheduler))->toBeFalse()
        ->and(array_key_exists('privileged', $scheduler))->toBeFalse();
    foreach (['image', 'env_file', 'user', 'read_only', 'cap_drop', 'security_opt', 'init', 'restart', 'stop_grace_period', 'tmpfs', 'volumes', 'networks'] as $key) {
        expect($scheduler[$key])->toBe($services['worker'][$key]);
    }
    expect(file_get_contents($root.'/native/workspace-staging-scheduler.service'))->toContain('ExecStart=/usr/bin/php artisan schedule:run')
        ->and(file_get_contents($root.'/native/workspace-staging-scheduler.timer'))->toContain('Persistent=false');
});

it('rejects external storage or providers in effective cached staging configuration without disclosing settings', function (): void {
    $root = dirname(__DIR__, 3);
    $dir = sys_get_temp_dir().'/workspace-staging-effective-'.bin2hex(random_bytes(10));
    mkdir($dir, 0700);
    $cache = $dir.'/config.php';
    $packages = $dir.'/packages.php';
    $services = $dir.'/services.php';
    $env = [
        'WORKSPACE_STAGING_GUARD' => 'staging-only', 'APP_ENV' => 'production', 'APP_DEBUG' => 'false',
        'APP_URL' => 'https://staging.test', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
        'APP_CONFIG_CACHE' => $cache, 'APP_PACKAGES_CACHE' => $packages, 'APP_SERVICES_CACHE' => $services,
        'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => 'workspace_staging', 'DB_SSLMODE' => 'verify-full',
        'DB_HOST' => '127.0.0.1', 'DB_PORT' => '1', 'DB_USERNAME' => 'synthetic', 'DB_PASSWORD' => 'test-only', 'DB_URL' => '',
        'SESSION_DRIVER' => 'database', 'SESSION_CONNECTION' => 'pgsql', 'SESSION_TABLE' => 'sessions',
        'REDIS_CLIENT' => 'predis', 'CACHE_STORE' => 'redis', 'REDIS_URL' => 'rediss://127.0.0.1:1',
        'REDIS_PREFIX' => 'workspace-staging:test:redis:', 'CACHE_PREFIX' => 'workspace-staging:test:cache:',
        'REDIS_CACHE_CONNECTION' => 'cache', 'REDIS_QUEUE_CONNECTION' => 'default',
        'QUEUE_CONNECTION' => 'redis', 'REDIS_QUEUE' => 'default', 'REDIS_QUEUE_RETRY_AFTER' => '90',
        'MAIL_MAILER' => 'smtp', 'STAGING_MAIL_SINK_CONFIRMED' => 'yes',
        'MAIL_HOST' => '127.0.0.1', 'MAIL_PORT' => '1', 'MAIL_SCHEME' => 'smtp', 'MAIL_USERNAME' => '', 'MAIL_PASSWORD' => '', 'MAIL_URL' => '',
        'BROADCAST_CONNECTION' => 'null', 'LOG_CHANNEL' => 'staging-discard', 'INERTIA_SSR_ENABLED' => 'false',
        'FILESYSTEM_DISK' => 'local', 'WORKSPACE_GOOGLE_CALENDAR_ENABLED' => 'false',
        'WORKSPACE_HUBSPOT_COMPANY_PREVIEW_ENABLED' => 'false', 'GITHUB_CI_ENABLED' => 'false', 'GITHUB_CI_BINDINGS' => '{}',
    ];
    foreach ([
        'WORKSPACE_GOOGLE_CALENDAR_EVENT_NAMESPACE', 'WORKSPACE_GOOGLE_CALENDAR_CLIENT_ID',
        'WORKSPACE_GOOGLE_CALENDAR_CLIENT_SECRET', 'WORKSPACE_GOOGLE_CALENDAR_REDIRECT_URI',
        'WORKSPACE_GOOGLE_CLIENT_ID', 'WORKSPACE_GOOGLE_CLIENT_SECRET', 'WORKSPACE_GOOGLE_REDIRECT_URI',
        'WORKSPACE_HUBSPOT_CLIENT_ID', 'WORKSPACE_HUBSPOT_CLIENT_SECRET', 'WORKSPACE_HUBSPOT_REDIRECT_URI',
        'GITHUB_CI_APP_PRIVATE_KEY_FILE', 'SLACK_BOT_USER_OAUTH_TOKEN', 'POSTMARK_API_KEY', 'RESEND_API_KEY',
        'AWS_ACCESS_KEY_ID', 'AWS_SECRET_ACCESS_KEY',
    ] as $key) {
        $env[$key] = '';
    }
    $run = fn (array $args): Process => (new Process([PHP_BINARY, ...$args], $root, $env, timeout: 15))->mustRun();
    $guard = fn (): Process => new Process([PHP_BINARY, $root.'/deploy/staging/bin/workspace-check-effective.php'], $root, $env, timeout: 15);
    try {
        $uncached = $guard();
        expect($uncached->run())->toBe(0)->and($uncached->getOutput())->toContain('No connection attempted.');
        $run(['artisan', 'config:cache', '--no-interaction']);
        $good = require $cache;
        expect($guard()->run())->toBe(0);
        $rawMismatch = new Process([PHP_BINARY, $root.'/deploy/staging/bin/workspace-check-effective.php'], $root, [...$env, 'WORKSPACE_INGRESS_TOPOLOGY' => 'cloudflare-tunnel'], timeout: 15);
        expect($rawMismatch->run())->toBe(2)
            ->and($rawMismatch->getErrorOutput())->toBe("Effective staging configuration rejected: ingress topology.\n");
        $privateMarker = 'PRIVATE-CONFIG-DO-NOT-OUTPUT';
        foreach ([
            ['workspace.ingress_topology', 'cloudflare-tunnel', 'ingress topology'],
            ['trustedproxy.proxies', '*', 'ingress topology'],
            ['session.driver', 'redis', 'session driver'],
            ['session.connection', 'other_database', 'session driver'],
            ['session.table', 'other_sessions', 'session driver'],
            ['filesystems.default', 's3', 'local storage'],
            ['integrations-google-calendar.enabled', true, 'outbound integration configuration'],
            ['integrations-google.client_secret', $privateMarker, 'outbound integration configuration'],
            ['integrations-hubspot.company_preview_enabled', true, 'outbound integration configuration'],
            ['integrations-github-ci.bindings', ['synthetic' => $privateMarker], 'outbound integration configuration'],
            ['services.slack.notifications.bot_user_oauth_token', $privateMarker, 'outbound integration configuration'],
            ['filesystems.disks.s3.secret', $privateMarker, 'outbound integration configuration'],
        ] as [$setting, $value, $failure]) {
            $cached = $good;
            Arr::set($cached, $setting, $value);
            file_put_contents($cache, '<?php return '.var_export($cached, true).';');
            $check = $guard();
            expect($check->run())->toBe(2)
                ->and($check->getErrorOutput())->toBe("Effective staging configuration rejected: {$failure}.\n")
                ->and($check->getOutput())->toBeEmpty()
                ->and($check->getErrorOutput())->not->toContain($privateMarker);
        }
    } finally {
        foreach ([$cache, $packages, $services, $dir.'/modules.php'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        rmdir($dir);
    }
});
