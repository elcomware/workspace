<?php

namespace Tests\Feature\Workspace;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class ProductionPreflightTest extends TestCase
{
    public function test_it_reports_safe_fixed_configuration_failures_without_disclosing_values(): void
    {
        config([
            'app.env' => 'local',
            'app.debug' => true,
            'app.url' => 'http://private-value.invalid?secret=hidden-value',
            'app.key' => 'invalid-secret-value',
            'session.secure' => null,
            'mail.default' => 'log',
        ]);

        $exit = Artisan::call('workspace:production-preflight', ['--origin' => 'https://work.example.invalid', '--topology' => 'forwarded']);
        $output = Artisan::output();

        $this->assertSame(1, $exit);
        $this->assertStringContainsString('FAIL: Production environment and debug disabled', $output);
        $this->assertStringContainsString('FAIL: Exact canonical HTTPS application origin', $output);
        $this->assertStringContainsString('FAIL: Valid application encryption key', $output);
        $this->assertStringContainsString('FAIL: Explicit encrypted secure session settings', $output);
        $this->assertStringContainsString('FAIL: Direct HTTPS topology declared', $output);
        $this->assertStringNotContainsString('hidden-value', $output);
        $this->assertStringNotContainsString('invalid-secret-value', $output);
    }

    public function test_it_passes_effective_production_settings_but_does_not_certify_the_host(): void
    {
        $this->app->instance('env', 'production');
        config([
            'app.env' => 'production',
            'app.debug' => false,
            'app.url' => 'https://work.example.invalid',
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
            'app.cipher' => 'AES-256-CBC',
            'workspace.public_registration' => false,
            'workspace.web_organization_creation' => false,
            'session.secure' => true,
            'session.http_only' => true,
            'session.same_site' => 'lax',
            'session.encrypt' => true,
            'session.driver' => 'database',
            'session.domain' => null,
            'session.path' => '/',
            'database.default' => 'pgsql',
            'database.redis.client' => 'predis',
            'queue.default' => 'redis',
            'cache.default' => 'redis',
            'mail.default' => 'smtp',
            'mail.mailers.smtp.host' => 'smtp.example.invalid',
            'mail.from.address' => 'workspace@example.invalid',
            'filesystems.disks.local.driver' => 'local',
            'filesystems.disks.local.root' => storage_path('app/private'),
            'filesystems.disks.public.driver' => 'local',
            'filesystems.disks.public.root' => storage_path('app/public'),
            'filesystems.disks.public.url' => 'https://work.example.invalid/storage',
        ]);

        $parameters = ['--origin' => 'https://work.example.invalid', '--topology' => 'direct'];
        $this->assertSame(0, Artisan::call('workspace:production-preflight', $parameters));
        $output = Artisan::output();
        $this->assertStringContainsString('PASS: Valid application encryption key', $output);
        $this->assertStringContainsString('HOST GATES (not verified by this command)', $output);
        $this->assertStringContainsString('Effective configuration passed; the deployment itself is not verified.', $output);
        $this->assertStringNotContainsString(base64_encode(str_repeat('k', 32)), $output);

        foreach (['workspace.public_registration', 'workspace.web_organization_creation'] as $flag) {
            config([$flag => true]);
            $this->assertSame(1, Artisan::call('workspace:production-preflight', $parameters));
            $this->assertStringContainsString('FAIL: Public registration and web organization creation disabled', Artisan::output());
            config([$flag => false]);
        }

        config(['app.url' => 'https://work.example.invalid/extra']);
        $this->assertSame(1, Artisan::call('workspace:production-preflight', $parameters));
        $this->assertStringContainsString('FAIL: Exact canonical HTTPS application origin', Artisan::output());

        foreach (['https://127.1', 'https://studio.localhost', 'https://work.example.invalid:443', 'https://work.example.invalid:0444'] as $origin) {
            config(['app.url' => $origin, 'filesystems.disks.public.url' => $origin.'/storage']);
            $this->assertSame(1, Artisan::call('workspace:production-preflight', ['--origin' => $origin, '--topology' => 'direct']));
            $this->assertStringContainsString('FAIL: Exact canonical HTTPS application origin', Artisan::output());
        }

        $origin = 'https://work.example.invalid:8443';
        config(['app.url' => $origin, 'filesystems.disks.public.url' => $origin.'/storage']);
        $this->assertSame(0, Artisan::call('workspace:production-preflight', ['--origin' => $origin, '--topology' => 'direct']));
    }
}
