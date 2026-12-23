<?php

use Illuminate\Contracts\Console\Kernel;
use Monolog\Handler\NullHandler;

// Non-network guard. Run from the isolated candidate root before and after config cache.
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$fail = static function (string $category): never {
    fwrite(STDERR, "Effective staging configuration rejected: {$category}.\n");
    exit(2);
};
$raw = static fn (string $name): string => (string) getenv($name);
$matches = static fn (string $config, string $environment): bool => (string) config($config) === $raw($environment);

if ($raw('WORKSPACE_STAGING_GUARD') !== 'staging-only' || config('app.env') !== 'production' || config('app.debug') !== false || ! $matches('app.url', 'APP_URL') || ! $matches('app.key', 'APP_KEY') || $raw('APP_KEY') === '') {
    $fail('application identity');
}
// Missing raw topology is backwards-compatible direct; explicit blank is not.
$rawTopology = getenv('WORKSPACE_INGRESS_TOPOLOGY');
if (($rawTopology === false ? 'direct' : $rawTopology) !== 'direct'
    || config('workspace.ingress_topology') !== 'direct'
    || ! in_array(config('trustedproxy.proxies'), [null, []], true)) {
    $fail('ingress topology');
}
if (config('database.default') !== 'pgsql' || config('database.connections.pgsql.database') !== 'workspace_staging' || $raw('DB_DATABASE') !== 'workspace_staging' || config('database.connections.pgsql.sslmode') !== 'verify-full' || $raw('DB_SSLMODE') !== 'verify-full' || $raw('DB_URL') !== '' || ! empty(config('database.connections.pgsql.url'))) {
    $fail('database target');
}
foreach (['host' => 'DB_HOST', 'port' => 'DB_PORT', 'username' => 'DB_USERNAME', 'password' => 'DB_PASSWORD'] as $field => $environment) {
    if ($raw($environment) === '' || ! $matches('database.connections.pgsql.'.$field, $environment)) {
        $fail('database identity');
    }
}
if ($raw('SESSION_DRIVER') !== 'database' || config('session.driver') !== 'database' || ! in_array(config('session.connection'), [null, 'pgsql'], true) || config('session.table') !== 'sessions') {
    $fail('session driver');
}
if (config('database.redis.client') !== 'predis' || ! str_starts_with($raw('REDIS_URL'), 'rediss://') || ! $matches('database.redis.default.url', 'REDIS_URL') || ! $matches('database.redis.cache.url', 'REDIS_URL') || ! $matches('database.redis.options.prefix', 'REDIS_PREFIX') || ! $matches('cache.prefix', 'CACHE_PREFIX') || ! str_starts_with($raw('REDIS_PREFIX'), 'workspace-staging:') || ! str_starts_with($raw('CACHE_PREFIX'), 'workspace-staging:') || config('cache.default') !== 'redis' || config('cache.stores.redis.connection') !== 'cache') {
    $fail('Redis target');
}
if (config('queue.default') !== 'redis' || config('queue.connections.redis.connection') !== 'default' || config('queue.connections.redis.queue') !== 'default' || (int) config('queue.connections.redis.retry_after') !== 90) {
    $fail('queue target');
}
if ($raw('STAGING_MAIL_SINK_CONFIRMED') !== 'yes' || config('mail.default') !== 'smtp' || config('mail.mailers.smtp.transport') !== 'smtp' || $raw('MAIL_URL') !== '' || ! empty(config('mail.mailers.smtp.url'))) {
    $fail('mail transport');
}
foreach (['host' => 'MAIL_HOST', 'port' => 'MAIL_PORT', 'username' => 'MAIL_USERNAME', 'password' => 'MAIL_PASSWORD', 'scheme' => 'MAIL_SCHEME'] as $field => $environment) {
    if (! $matches('mail.mailers.smtp.'.$field, $environment)) {
        $fail('mail sink identity');
    }
}
if ($raw('MAIL_HOST') === '' || $raw('MAIL_PORT') === '' || ! in_array(config('broadcasting.default'), [null, 'null'], true) || config('inertia.ssr.enabled') !== false || config('logging.default') !== 'staging-discard' || config('logging.channels.staging-discard.handler') !== NullHandler::class) {
    $fail('external services or diagnostics');
}
if (config('filesystems.default') !== 'local') {
    $fail('local storage');
}
if (config('integrations-google-calendar.enabled') !== false
    || config('integrations-hubspot.company_preview_enabled') !== false
    || config('integrations-github-ci.enabled') !== false
    || config('integrations-github-ci.bindings') !== []) {
    $fail('outbound integration configuration');
}
foreach ([
    'integrations-google-calendar.event_namespace',
    'integrations-google-calendar.client_id',
    'integrations-google-calendar.client_secret',
    'integrations-google-calendar.redirect_uri',
    'integrations-google.client_id',
    'integrations-google.client_secret',
    'integrations-google.redirect_uri',
    'integrations-hubspot.client_id',
    'integrations-hubspot.client_secret',
    'integrations-hubspot.redirect_uri',
    'integrations-github-ci.private_key_file',
    'services.slack.notifications.bot_user_oauth_token',
    'services.postmark.key',
    'services.resend.key',
    'services.ses.key',
    'services.ses.secret',
    'filesystems.disks.s3.key',
    'filesystems.disks.s3.secret',
] as $setting) {
    if (! in_array(config($setting), [null, ''], true)) {
        $fail('outbound integration configuration');
    }
}
echo "Effective staging configuration passed. No connection attempted.\n";
