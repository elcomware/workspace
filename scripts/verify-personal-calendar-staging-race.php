<?php

declare(strict_types=1);

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Delivery\Services\PersonalWork\PersonalTodos;
use Modules\Delivery\Services\PersonalWork\RecurrenceRule;
use Modules\Integrations\Services\Google\PersonalGoogleCalendarConnections;
use Modules\Integrations\Services\Google\StagePersonalCalendarEvent;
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

if (($argv[1] ?? null) === '--stage-worker') {
    check(count($argv) === 7, 'Invalid worker argument count.');
    [$orgId, $userId, $occId, $version, $generation] = array_map('intval', array_slice($argv, 2));
    $org = Organization::query()->findOrFail($orgId);
    $user = User::query()->findOrFail($userId);
    printf("PID:%d\n", DB::selectOne('select pg_backend_pid() as pid')->pid);
    fflush(STDOUT);
    try {
        $result = ['status' => 200, 'id' => app(StagePersonalCalendarEvent::class)->stage($org, $user, $occId, $version, $generation)];
    } catch (HttpException $e) {
        $result = ['status' => $e->getStatusCode()];
    }
    Http::assertNothingSent();
    echo 'RESULT:'.json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL;
    exit(0);
}

check(($argv[1] ?? null) === null, 'Unrecognised option.');
check(User::query()->count() === 0 && DB::table('personal_calendar_outbox')->count() === 0, 'Run in a newly migrated disposable database only.');
$owner = User::factory()->create(['email_verified_at' => now()]);
$org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Calendar race fixture', 'pcal-race-fixture');
$member = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
$consent = app(PersonalGoogleCalendarConnections::class);
$connect = function () use ($consent, $org, $owner): object {
    $session = 'synthetic-session';
    parse_str((string) parse_url($consent->start($org, $owner, $session), PHP_URL_QUERY), $state);
    check(is_string($state['state'] ?? null) && $consent->complete($org, $owner, $session, $state['state'], 'fake-code', 'https://accounts.google.com'), 'Synthetic consent failed.');

    return DB::table('personal_google_calendar_connections')->where('organization_id', $org->id)->sole();
};
$occurrence = function (string $title) use ($org, $member): object {
    $date = now('UTC')->toDateString();
    $todos = app(PersonalTodos::class);
    $series = $todos->create($org, $member, $title, null, new RecurrenceRule($date, 'once'), 'UTC');
    $todos->materialize($series, $org->id, $date);

    return DB::table('personal_todo_occurrences')->where('series_id', $series)->sole();
};
$children = [];
$worker = function (object $occ, object $conn) use ($org, $owner, &$children): Process {
    $child = new Process([PHP_BINARY, __FILE__, '--stage-worker', (string) $org->id, (string) $owner->id, (string) $occ->id, (string) $occ->version, (string) $conn->generation], dirname(__DIR__), timeout: 25);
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
try {
    $conn = $connect();
    $a = $occurrence('synthetic duplicate');
    DB::beginTransaction();
    // Block both on the first shared lock. Avoid an artificial inversion.
    Membership::query()->whereKey($member->id)->lockForUpdate()->sole();
    $left = $worker($a, $conn);
    $right = $worker($a, $conn);
    proveBlocked($left, $coordinator);
    proveBlocked($right, $coordinator);
    DB::commit();
    $l = receipt($left);
    $r = receipt($right);
    check($l === $r && $l['status'] === 200
        && DB::table('personal_calendar_event_maps')->count() === 1
        && DB::table('personal_calendar_outbox')->count() === 1
        && DB::table('personal_calendar_outbox')->where('id', $l['id'])->value('state') === 'pending', 'Duplicate staging did not converge.');
    echo "Duplicate: both blocked; one persisted mapping and one shared pending receipt.\n";

    $b = $occurrence('synthetic disconnect race');
    $connectionOnly = getenv('PCAL_DISCONNECT_CONNECTION_ONLY') === '1';
    DB::beginTransaction();
    if ($connectionOnly) {
        DB::table('personal_google_calendar_connections')->where('id', $conn->id)->lockForUpdate()->sole();
    } else {
        Membership::query()->whereKey($member->id)->lockForUpdate()->sole();
    }
    $late = $worker($b, $conn);
    proveBlocked($late, $coordinator);
    // The already committed job is cancelled inside the outer disconnect transaction.
    $consent->disconnect($org, $owner);
    check(DB::table('personal_calendar_outbox')->where('id', $l['id'])->value('state') === 'cancelled'
        && DB::table('personal_google_calendar_connections')->where('id', $conn->id)->value('refresh_token') === null,
        'Local cancellation and credential clearing not visible together.');
    DB::commit();
    check(receipt($late) === ['status' => 409]
        && DB::table('personal_calendar_event_maps')->count() === 1
        && DB::table('personal_calendar_outbox')->count() === 1
        && DB::table('personal_calendar_outbox')->where('state', 'pending')->count() === 0, 'Disconnect race violated local generation fence.');
    Http::assertSentCount(2);
    echo 'Disconnect: real blocker on '.($connectionOnly ? 'connection' : 'membership')."; pending receipt cancelled with credentials; delayed stage 409; no second map or job.\n";
} finally {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    foreach ($children as $child) {
        if ($child->isRunning()) {
            $child->stop(0);
        }
    }
}
