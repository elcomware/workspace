<?php

use Symfony\Component\Yaml\Yaml;

it('keeps transactional commerce checkout workers disabled by default and isolated in both candidate stacks', function (string $environment): void {
    $root = dirname(__DIR__, 3).'/deploy/'.$environment;
    $services = Yaml::parseFile($root.'/container/compose.yaml')['services'];
    $commerce = $services['commerce-worker'];
    expect($commerce['profiles'])->toBe(['commerce'])
        ->and($commerce['command'])->toBe(['php', 'artisan', 'queue:work', 'commerce_checkout_database', '--queue=commerce-checkout', '--tries=1', '--timeout=90', '--sleep=1', '--no-interaction'])
        ->and($commerce['stop_grace_period'])->toBe('120s')
        ->and($commerce['healthcheck']['test'])->toBe(['CMD', 'php', 'artisan', 'workspace:failed-jobs-count', '--no-interaction', '--quiet'])
        ->and(array_key_exists('ports', $commerce))->toBeFalse()
        ->and(array_key_exists('privileged', $commerce))->toBeFalse()
        ->and($commerce['mem_limit'])->toBe('384m')
        ->and($commerce['cpus'])->toBe('0.20');
    foreach (['image', 'env_file', 'user', 'read_only', 'cap_drop', 'security_opt', 'init', 'restart', 'tmpfs', 'volumes', 'networks'] as $key) {
        expect($commerce[$key])->toBe($services['worker'][$key]);
    }
    expect($services['scheduler']['profiles'])->toBe(['scheduler']);
})->with(['staging', 'production']);

it('keeps native staging commerce worker independently startable and restricted', function (): void {
    $unit = file_get_contents(dirname(__DIR__, 3).'/deploy/staging/native/workspace-staging-commerce-worker.service');
    expect($unit)->toContain('User=workspace-staging', 'EnvironmentFile=/etc/workspace-staging/runtime.env', 'ExecStartPre=/usr/local/libexec/workspace-check-runtime',
        'ExecStart=/usr/bin/php artisan queue:work commerce_checkout_database --queue=commerce-checkout --tries=1 --timeout=90 --sleep=1 --no-interaction',
        'TimeoutStopSec=120', 'MemoryMax=384M', 'CPUQuota=20%', 'NoNewPrivileges=true', 'ProtectSystem=strict', 'ProtectHome=true');
});
