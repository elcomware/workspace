<?php

declare(strict_types=1);

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Delivery\Services\PersonalWork\PersonalTodos;
use Modules\Delivery\Services\PersonalWork\RecurrenceRule;
use Modules\Integrations\Services\Google\CalendarTransportReceipt;
use Modules\Integrations\Services\Google\CalendarTransportState;
use Modules\Integrations\Services\Google\DeliverPersonalCalendarEvent;
use Modules\Integrations\Services\Google\PersonalCalendarProvisioning;
use Modules\Integrations\Services\Google\PersonalGoogleCalendarConnections;
use Modules\Integrations\Services\Google\PersonalGoogleCalendarOAuth;
use Modules\Integrations\Services\Google\StagePersonalCalendarEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

$name = getenv('PCAL_RACE_DB');
$host = DB::connection()->getConfig('host');
check($app->environment('testing') && DB::getDriverName() === 'pgsql'
    && is_string($name) && preg_match('/\Aworkspace_pcal_race_[a-z0-9_]{1,32}\z/', $name) === 1
    && DB::connection()->getDatabaseName() === $name && in_array($host, ['127.0.0.1', 'localhost', '::1'], true), 'Disposable local PostgreSQL only.');
check(DB::selectOne('select current_database() as name')->name === $name, 'Unexpected database.');
DB::statement("SET lock_timeout = '10s'");
DB::statement("SET statement_timeout = '15s'");
config([
    'mail.default' => 'array',
    'app.url' => 'https://workspace.example.test',
    'integrations-google-calendar.client_id' => 'race-worker-client',
    'integrations-google-calendar.client_secret' => 'race-worker-secret',
    'integrations-google-calendar.redirect_uri' => 'https://workspace.example.test/integrations/connections/google-calendar/callback',
    'integrations-google-calendar.event_namespace' => 'race-worker-calendar-local',
]);
Http::preventStrayRequests();
$calendar = 'race-worker@group.calendar.google.com';
$events = 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode($calendar).'/events';

if (($argv[1] ?? '') === '--worker') {
    check(count($argv) === 7, 'Worker argument count.');
    [$orgId, $userId, $job] = array_map('intval', array_slice($argv, 2, 3));
    $mode = $argv[5];
    $dir = $argv[6];
    check(in_array($mode, ['first', 'second'], true) && is_dir($dir), 'Worker fixture arguments.');
    Http::fake([$events.'?*' => function (Request $request) use ($mode, $dir) {
        check($mode === 'first' && $request->method() === 'POST', 'Second worker must not reach provider.');
        file_put_contents($dir.'/started', 'fake provider POST');
        $until = microtime(true) + 10;
        while (! file_exists($dir.'/release') && microtime(true) < $until) {
            usleep(20000);
        }
        check(file_exists($dir.'/release'), 'Provider fixture timed out.');

        return Http::response($request->data() + ['etag' => '"race-event-v1"']);
    }]);
    try {
        $result = app(DeliverPersonalCalendarEvent::class)->deliver(Organization::findOrFail($orgId), User::findOrFail($userId), $job);
        check($mode === 'first' && $result === CalendarTransportState::Confirmed, 'Unexpected success.');
        Http::assertSentCount(1);
        echo "CONFIRMED\n";
    } catch (HttpException $error) {
        check($mode === 'second' && $error->getStatusCode() === 409, 'Unexpected refusal.');
        Http::assertNothingSent();
        echo "REFUSED\n";
    }
    exit;
}
check(($argv[1] ?? null) === null && User::query()->count() === 0, 'Use freshly migrated isolated database.');
Http::fake([
    'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake-worker-access', 'refresh_token' => 'fake-worker-refresh', 'expires_in' => 3600, 'token_type' => 'Bearer', 'scope' => 'openid https://www.googleapis.com/auth/userinfo.email https://www.googleapis.com/auth/calendar.app.created']),
    'https://openidconnect.googleapis.com/v1/userinfo' => Http::response(['sub' => 'race-worker-subject', 'email' => 'race@example.test', 'email_verified' => true]),
]);
$owner = User::factory()->create(['email_verified_at' => now()]);
$org = app(OrganizationProvisioning::class)->bootstrap($owner, 'Delivery race fixture', 'delivery-race-fixture');
$member = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
$consent = app(PersonalGoogleCalendarConnections::class);
parse_str((string) parse_url($consent->start($org, $owner, 'race-worker-session'), PHP_URL_QUERY), $query);
check(is_string($query['state'] ?? null) && $consent->complete($org, $owner, 'race-worker-session', $query['state'], 'fake-code', PersonalGoogleCalendarOAuth::ISSUER), 'Consent fixture failed.');
$generation = (int) DB::table('personal_google_calendar_connections')->where('organization_id', $org->id)->value('generation');
$provision = app(PersonalCalendarProvisioning::class);
$id = $provision->request($org, $owner, $generation)['id'];
$capability = $provision->begin($org, $owner, $generation, $id);
$provision->authorizeDispatch($org, $owner, $generation, $id, $capability);
$provision->finish($org, $owner, $generation, $id, $capability, new CalendarTransportReceipt(CalendarTransportState::Confirmed, calendarId: $calendar));
$jobs = [];
$today = now('UTC')->toDateString();
foreach (['First', 'Second'] as $title) {
    $todos = app(PersonalTodos::class);
    $series = $todos->create($org, $member, $title, '', new RecurrenceRule($today, 'once'), 'UTC');
    $todos->materialize($series, $org->id, $today);
    $occurrence = DB::table('personal_todo_occurrences')->where('series_id', $series)->sole();
    $jobs[] = app(StagePersonalCalendarEvent::class)->stage($org, $owner, (int) $occurrence->id, 1, $generation);
}
$dir = sys_get_temp_dir().'/pcal-delivery-race-'.bin2hex(random_bytes(12));
check(mkdir($dir, 0700), 'Unable to create fixture barrier.');
$worker = fn (int $job, string $mode) => new Process([PHP_BINARY, __FILE__, '--worker', (string) $org->id, (string) $owner->id, (string) $job, $mode, $dir], dirname(__DIR__), timeout: 20);
$a = $worker($jobs[0], 'first');
$b = $worker($jobs[1], 'second');
try {
    $a->start();
    $until = microtime(true) + 8;
    while (! file_exists($dir.'/started') && $a->isRunning() && microtime(true) < $until) {
        usleep(20000);
    }
    check(file_exists($dir.'/started'), 'First provider flight did not start: '.$a->getErrorOutput());
    check(DB::table('personal_calendar_outbox')->where('id', $jobs[0])->value('state') === 'running', 'First job not durably claimed.');
    $b->mustRun();
    check(trim($b->getOutput()) === 'REFUSED', 'Expected second process refusal.');
    check(DB::table('personal_calendar_outbox')->where('id', $jobs[1])->value('state') === 'pending', 'Second job changed.');
    file_put_contents($dir.'/release', 'go');
    check($a->wait() === 0 && trim($a->getOutput()) === 'CONFIRMED', 'First provider fixture failed: '.$a->getErrorOutput());
    check(DB::table('personal_calendar_outbox')->where('id', $jobs[0])->value('state') === 'delivered', 'No verified delivery receipt.');
    echo "Two separate processes: one real fake-provider flight, second refused before any call, first verified receipt persisted.\n";
} finally {
    foreach ([$a, $b] as $child) {
        if ($child->isRunning()) {
            $child->stop(0);
        }
    }
    foreach (['started', 'release'] as $file) {
        if (file_exists($dir.'/'.$file)) {
            unlink($dir.'/'.$file);
        }
    }
    rmdir($dir);
}
