<?php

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
