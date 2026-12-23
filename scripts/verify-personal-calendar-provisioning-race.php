<?php

declare(strict_types=1);

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Integrations\Services\Google\CalendarTransportReceipt;
use Modules\Integrations\Services\Google\CalendarTransportState;
use Modules\Integrations\Services\Google\PersonalCalendarProvisioning;
use Modules\Integrations\Services\Google\PersonalGoogleCalendarConnections;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function check(bool $condition, string $why): void
{
    if (! $condition) {
        throw new RuntimeException($why);
    }
}

$db = DB::connection();
$name = getenv('PCAL_RACE_DB');
$host = $db->getConfig('host');
check($app->environment('testing') && $db->getDriverName() === 'pgsql'
    && is_string($name) && preg_match('/\Aworkspace_pcal_race_[a-z0-9_]{1,32}\z/', $name) === 1
    && $db->getDatabaseName() === $name
    && is_string($host) && (in_array($host, ['127.0.0.1', 'localhost', '::1'], true) || str_starts_with($host, '/')),
    'Require APP_ENV=testing and explicit isolated, local PostgreSQL race database.');
check(DB::selectOne('select current_database() as name')->name === $name, 'Connected to unexpected PostgreSQL database.');
DB::statement("SET lock_timeout = '12s'");
DB::statement("SET statement_timeout = '20s'");
config([
    'mail.default' => 'array',
    'app.url' => 'https://workspace.example.test',
    'integrations-google-calendar.client_id' => 'race-fixture-client',
    'integrations-google-calendar.client_secret' => 'race-fixture-secret',
    'integrations-google-calendar.redirect_uri' => 'https://workspace.example.test/integrations/connections/google-calendar/callback',
    'integrations-google-calendar.event_namespace' => 'race-fixture-calendar-local',
]);
Http::preventStrayRequests();
Http::fake([
    'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'race-access', 'refresh_token' => 'race-refresh', 'expires_in' => 3600, 'token_type' => 'Bearer', 'scope' => 'openid https://www.googleapis.com/auth/userinfo.email https://www.googleapis.com/auth/calendar.app.created']),
    'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(['sub' => 'pcal-race-subject', 'email' => 'race@example.test', 'email_verified' => true]),
]);

if (in_array($argv[1] ?? '', ['--begin', '--dispatch'], true)) {
    check(count($argv) === 6 || count($argv) === 7, 'Worker argument count.');
    [$orgId, $userId, $generation, $id] = array_map('intval', array_slice($argv, 2, 4));
    $org = Organization::query()->findOrFail($orgId);
    $user = User::query()->findOrFail($userId);
    $service = app(PersonalCalendarProvisioning::class);
    printf("PID:%d\n", DB::selectOne('select pg_backend_pid() as pid')->pid);
    fflush(STDOUT);
    try {
        if ($argv[1] === '--begin') {
            $capability = $service->begin($org, $user, $generation, $id);
            umask(0077);
            check(file_put_contents($argv[6], $capability, LOCK_EX) === 64, 'Unable to store synthetic capability privately.');
        } else {
            $capability = getenv('PCAL_SYNTHETIC_CAPABILITY');
            check(is_string($capability), 'Missing synthetic capability.');
            $service->authorizeDispatch($org, $user, $generation, $id, $capability);
        }
        $status = 200;
    } catch (HttpException $e) {
        $status = $e->getStatusCode();
    }
    Http::assertNothingSent();
    echo 'RESULT:'.json_encode(['status' => $status], JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
}
check(($argv[1] ?? null) === null, 'Unrecognised option.');
check(User::query()->count() === 0 && DB::table('personal_calendar_provisions')->count() === 0, 'Run against newly migrated disposable database only.');
$fixture = function (string $slug): array {
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Provision race fixture', $slug);
    $member = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
    $consent = app(PersonalGoogleCalendarConnections::class);
    $session = 'synthetic-session';
    parse_str((string) parse_url($consent->start($org, $owner, $session), PHP_URL_QUERY), $state);
    check(is_string($state['state'] ?? null) && $consent->complete($org, $owner, $session, $state['state'], 'fake-code', 'https://accounts.google.com'), 'Synthetic consent failed.');
    $conn = DB::table('personal_google_calendar_connections')->where('organization_id', $org->id)->sole();
    $generation = (int) $conn->generation;
    $id = app(PersonalCalendarProvisioning::class)->request($org, $owner, $generation)['id'];

    return [$org, $owner, $member, $conn, $generation, $id];
};
$children = [];
$worker = function (string $mode, array $f, ?string $path = null, ?string $capability = null) use (&$children): Process {
    [$org, $owner, , , $generation, $id] = $f;
    $args = [PHP_BINARY, __FILE__, $mode, (string) $org->id, (string) $owner->id, (string) $generation, (string) $id];
    if ($path !== null) {
        $args[] = $path;
    }
    $child = new Process($args, dirname(__DIR__), $capability === null ? null : ['PCAL_SYNTHETIC_CAPABILITY' => $capability], timeout: 25);
    $children[] = $child;
    $child->start();

    return $child;
};
// Find a backend waiting directly on coordinator, or queued behind another
// worker also waiting on coordinator (PostgreSQL lock queue soft blocker).
function blockedBy(int $waiter, int $target, array $seen = []): bool
{
    if (isset($seen[$waiter])) {
        return false;
    }
    $seen[$waiter] = true;
    $rows = DB::select('select unnest(pg_blocking_pids(cast(? as integer))) as pid', [$waiter]);
    foreach ($rows as $row) {
        if ((int) $row->pid === $target || blockedBy((int) $row->pid, $target, $seen)) {
            return true;
        }
    }

    return false;
}

function proveBlocked(Process $child, int $coordinator): void
{
    $until = microtime(true) + 8;
    do {
        if (preg_match('/^PID:(\d+)$/m', $child->getOutput(), $match) === 1
            && blockedBy((int) $match[1], $coordinator)) {
            return;
        }
        check($child->isRunning(), 'Worker finished before barrier: '.$child->getErrorOutput().$child->getOutput());
        usleep(20_000);
    } while (microtime(true) < $until);
    throw new RuntimeException('No PostgreSQL blocker chain to coordinator before timeout.');
}

function receipt(Process $child): array
{
    check($child->wait() === 0, 'Failed worker: '.$child->getErrorOutput().$child->getOutput());
    check(preg_match('/^RESULT:(.+)$/m', $child->getOutput(), $match) === 1, 'Missing receipt.');

    return json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
}

$coordinator = (int) DB::selectOne('select pg_backend_pid() as pid')->pid;
$secretFiles = [tempnam(sys_get_temp_dir(), 'pcal-begin-a-'), tempnam(sys_get_temp_dir(), 'pcal-begin-b-')];
check(is_string($secretFiles[0]) && is_string($secretFiles[1]), 'Private temporary files required.');
try {
    $first = $fixture('pcal-provision-race-a');
    [$org, $owner, $member, $conn, $generation, $id] = $first;
    DB::beginTransaction();
    Membership::query()->whereKey($member->id)->lockForUpdate()->sole();
    $left = $worker('--begin', $first, $secretFiles[0]);
    $right = $worker('--begin', $first, $secretFiles[1]);
    proveBlocked($left, $coordinator);
    proveBlocked($right, $coordinator);
    DB::commit();
    $statuses = [receipt($left)['status'], receipt($right)['status']];
    sort($statuses);
    check($statuses === [200, 409], 'Exactly one begin must win.');
    $cap = file_get_contents($secretFiles[0]) ?: file_get_contents($secretFiles[1]);
    check(is_string($cap) && strlen($cap) === 64, 'Expected private winning capability.');
    check(DB::table('personal_calendar_provisions')->where('id', $id)->value('state') === 'sending', 'Sending claim not persisted.');
    echo "Begin: two PostgreSQL waiters, one capability, one 409.\n";
    DB::beginTransaction();
    Membership::query()->whereKey($member->id)->lockForUpdate()->sole();
    $left = $worker('--dispatch', $first, capability: $cap);
    $right = $worker('--dispatch', $first, capability: $cap);
    proveBlocked($left, $coordinator);
    proveBlocked($right, $coordinator);
    DB::commit();
    $statuses = [receipt($left)['status'], receipt($right)['status']];
    sort($statuses);
    check($statuses === [200, 409] && DB::table('personal_calendar_provisions')->where('id', $id)->value('dispatched_at') !== null, 'Exactly one dispatch must win.');
    echo "Dispatch: two PostgreSQL waiters, same capability, one irreversible dispatch.\n";
    $second = $fixture('pcal-provision-race-b');
    [$org2,$owner2,,$conn2,$generation2,$id2] = $second;
    $cap2 = app(PersonalCalendarProvisioning::class)->begin($org2, $owner2, $generation2, $id2);
    DB::beginTransaction();
    DB::table('personal_google_calendar_connections')->where('id', $conn2->id)->lockForUpdate()->sole();
    $late = $worker('--dispatch', $second, capability: $cap2);
    proveBlocked($late, $coordinator);
    app(PersonalGoogleCalendarConnections::class)->disconnect($org2, $owner2);
    check(DB::table('personal_calendar_provisions')->where('id', $id2)->value('state') === 'invalidated' && DB::table('personal_google_calendar_connections')->where('id', $conn2->id)->value('refresh_token') === null, 'Disconnect must invalidate claim with credentials.');
    DB::commit();
    check(receipt($late)['status'] === 409 && DB::table('personal_calendar_provisions')->where('id', $id2)->value('dispatched_at') === null, 'Late dispatch must be denied.');
    app(PersonalGoogleCalendarConnections::class)->disconnect($org, $owner);
    try {
        app(PersonalCalendarProvisioning::class)->finish($org, $owner, $generation, $id, $cap, new CalendarTransportReceipt(CalendarTransportState::Confirmed, calendarId: 'fake@group.calendar.google.com'));
        throw new RuntimeException('Late receipt incorrectly accepted.');
    } catch (HttpException $e) {
        check($e->getStatusCode() === 409, 'Expected stale receipt 409.');
    }
    check(DB::table('personal_calendar_provisions')->whereNotNull('provider_calendar_id')->count() === 0, 'Late receipt repointed destination.');
    Http::assertSentCount(4);
    echo "Disconnect: real connection blocker, late dispatch 409; separately dispatched claim cannot persist late receipt. No provider calls.\n";
} finally {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    foreach ($children as $child) {
        if ($child->isRunning()) {
            $child->stop(0);
        }
    }
    foreach ($secretFiles as $file) {
        if (is_string($file)) {
            @unlink($file);
        }
    }
}
