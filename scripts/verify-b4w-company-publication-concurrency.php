<?php

declare(strict_types=1);

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Actions\GrantRoleAssignment;
use Modules\Access\Models\Role;
use Modules\Access\Models\Unit;
use Modules\Strategy\Models\AnnualPlan;
use Modules\Strategy\Models\B4wCompanyPublication;
use Modules\Strategy\Models\Indicator;
use Modules\Strategy\Models\Measurement;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Services\B4wCompanyPlans;
use Modules\Strategy\Services\B4wFivePointPresentation;
use Modules\Strategy\Services\PrepareB4wCompanyReview;
use Modules\Strategy\Services\PublishB4wCompany;
use Symfony\Component\Process\Process;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}
function out(array $record): void
{
    echo json_encode($record, JSON_THROW_ON_ERROR).PHP_EOL;
    flush();
}
check($app->environment('testing') && DB::getDriverName() === 'pgsql', 'Testing PostgreSQL only.');
$database = (string) DB::scalar('select current_database()');
check(DB::getDriverName() === 'pgsql', 'PostgreSQL only.');
check($database === getenv('B4W_RACE_DB') && preg_match('/^b4w_race_[a-z0-9_]+$/D', $database) === 1, 'Use a fresh, migrated database named b4w_race_*. This script refuses other databases.');
check(DB::transactionLevel() === 0, 'No outer transaction.');

if (($argv[1] ?? '') === 'worker') {
    $f = json_decode($argv[2], true, 512, JSON_THROW_ON_ERROR);
    DB::statement("SET application_name = 'b4w-race-worker'");
    out(['pid' => (int) DB::scalar('select pg_backend_pid()')]);
    try {
        if (($f['operation'] ?? 'publish') === 'revoke') {
            DB::table('role_assignments')->where('organization_id', $f['org'])->where('id', $f['assignment'])->update(['ends' => now()->subMinute()]);
            out(['revoked' => true]);
            exit(0);
        }
        if (isset($f['barrier'])) {
            $paused = false;
            DB::listen(function ($event) use ($f, &$paused): void {
                // Real query barrier after first count of measurements, before series
                // pulls actuals. In RR, subsequent select must see the same snapshot.
                $sql = strtolower($event->sql);
                if ($paused || ! str_contains($sql, 'measurements') || ! str_contains($sql, 'count(')) {
                    return;
                }
                $paused = true;
                out(['barrier' => 'measurement_count']);
                $deadline = microtime(true) + 15;
                while (! is_file($f['barrier'])) {
                    if (microtime(true) > $deadline) {
                        throw new RuntimeException('Barrier timeout.');
                    }
                    usleep(20000);
                }
            });
        }
        $org = Organization::query()->findOrFail($f['org']);
        $member = Membership::query()->findOrFail($f['member']);
        $publisher = app(PublishB4wCompany::class);
        $id = isset($f['review_token']) ? $publisher->handleReviewed($org, $member, $f['plan'], $f['review_token'], 'Synthetic reviewed probe') : $publisher->handle($org, $member, $f['plan'], $f['year'], $f['version'], $f['previous'] ?? null, 'Synthetic concurrency probe');
        out(['published' => $id]);
        exit(0);
    } catch (Throwable $e) {
        // Exception class and safe message only. This is synthetic test data.
        out(['exception' => $e::class, 'message' => $e->getMessage()]);
        exit(2);
    }
}

function fixture(): array
{
    $slug = 'b4w-race-'.bin2hex(random_bytes(5));
    $org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'B4W race fixture', $slug, 'XOF');
    $owner = Membership::query()->where('organization_id', $org->id)->sole();
    $member = Membership::create(['organization_id' => $org->id, 'user_id' => User::factory()->create()->id, 'status' => 'active']);
    $role = Role::create(['organization_id' => $org->id, 'code' => 'b4w-publisher', 'title' => 'B4W publisher']);
    $permission = DB::table('permissions')->where('organization_id', $org->id)->where('code', 'strategy.manage')->sole();
    $role->permissions()->attach($permission->id, ['organization_id' => $org->id]);
    $pivot = (int) DB::table('role_permissions')->where('organization_id', $org->id)->where('role_id', $role->id)->where('permission_id', $permission->id)->value('id');
    $assignment = app(GrantRoleAssignment::class)->handle($org, $owner, ['member_id' => $member->id, 'role_id' => $role->id, 'starts' => now()->subDay()->toIso8601String()]);
    $codes = app(AccessControl::class)->effectivePermissionCodes($member);
    check($codes === ['strategy.manage'], 'Unexpected fallback grant: '.json_encode($codes));
    $year = (int) now()->format('Y') - 1;
    $plan = StrategicPlan::create(['organization_id' => $org->id, 'name' => 'Prior year score', 'starts' => "$year-01-01", 'ends' => "$year-12-31", 'purpose' => 'Better work', 'status' => 'active', 'owner_id' => $owner->id]);
    $anchors = [];
    foreach (['DIR', 'OPS'] as $code) {
        $unit = Unit::create(['organization_id' => $org->id, 'name' => "Race $code", 'code' => $code.'-'.substr($slug, -5)]);
        $anchors[] = AnnualPlan::create(['organization_id' => $org->id, 'plan_id' => $plan->id, 'year' => $year, 'unit_id' => $unit->id, 'owner_id' => $owner->id]);
    }
    $rules = [];
    $metrics = [];
    $measurements = [];
    foreach (['people', 'process', 'purpose'] as $i => $pillar) {
        $objective = Objective::create(['organization_id' => $org->id, 'annual_plan_id' => $anchors[$i === 2 ? 1 : 0]->id, 'pillar' => $pillar, 'title' => ucfirst($pillar), 'owner_id' => $owner->id, 'weight' => '100', 'due_on' => "$year-12-31", 'level' => 'company']);
        $metric = Indicator::create(['organization_id' => $org->id, 'objective_id' => $objective->id, 'name' => ucfirst($pillar).' metric', 'unit' => '%', 'baseline' => '0', 'target' => '100', 'direction' => 'increase', 'cadence' => 'monthly']);
        $measurement = Measurement::create(['organization_id' => $org->id, 'indicator_id' => $metric->id, 'period_end' => "$year-12-21", 'actual' => $i === 2 ? '12.5' : '100', 'note' => 'Private source narrative', 'recorded_by' => $owner->id, 'recorded_at' => now()]);
        $metrics[] = $metric->id;
        $measurements[] = $measurement->id;
        $rules[$pillar] = [['key' => $pillar.'-01', 'label' => ['en' => ucfirst($pillar), 'fr' => 'Élément'], 'weight' => 1000000, 'leaves' => [['indicator' => $metric->id, 'weight' => 1000000, 'domain' => $i === 2 ? 'operations' : 'strategic', 'function' => 'management']]]];
    }
    $version = app(B4wCompanyPlans::class)->record($org, $owner, $plan->id, $year, null, $rules);

    return ['org' => $org->id, 'owner' => $owner->id, 'member' => $member->id, 'user' => $member->user_id, 'assignment' => $assignment->id, 'pivot' => $pivot, 'role' => $role->id, 'plan' => $plan->id, 'year' => $year, 'version' => $version, 'rules' => $rules, 'metrics' => $metrics, 'measurements' => $measurements];
}
function startWorker(array $fixture): Process
{
    $p = new Process([PHP_BINARY, __FILE__, 'worker', json_encode($fixture, JSON_THROW_ON_ERROR)], getcwd());
    $p->setTimeout(25);
    $p->start();

    return $p;
}
function events(Process $p): array
{
    $p->isRunning();
    $rows = [];
    foreach (preg_split('/\R/', trim($p->getOutput())) ?: [] as $line) {
        $x = json_decode($line, true);
        if (is_array($x)) {
            $rows[] = $x;
        }
    }

    return $rows;
}
function findEvent(Process $p, string $key): mixed
{
    foreach (events($p) as $r) {
        if (array_key_exists($key, $r)) {
            return $r[$key];
        }
    }

    return null;
}
function waitUntil(callable $predicate, string $label, float $seconds = 3.5): mixed
{
    $deadline = microtime(true) + $seconds;
    do {
        $value = $predicate();
        if ($value !== null && $value !== false) {
            return $value;
        }
        usleep(20000);
    } while (microtime(true) < $deadline);
    throw new RuntimeException('Timeout awaiting '.$label);
}
function workerPid(Process $p): int
{
    return (int) waitUntil(fn () => findEvent($p, 'pid'), 'worker pid');
}
function blocked(Process $p, int $by): void
{
    $pid = workerPid($p);
    waitUntil(function () use ($pid, $by, $p) {
        if (! $p->isRunning()) {
            throw new RuntimeException('Worker exited before blocking: '.$p->getOutput().' '.$p->getErrorOutput());
        }

        return (int) DB::scalar('select case when ?::int = any(pg_blocking_pids(?::int)) then 1 else 0 end', [$by, $pid]) === 1;
    }, "worker $pid blocked by $by");
    out(['blocked_pid' => $pid, 'blocking_pid' => $by]);
}
function finish(Process $p): array
{
    $p->wait();
    $rows = events($p);
    $last = end($rows);
    if (! is_array($last) || (! isset($last['published']) && ! isset($last['exception']) && ! isset($last['revoked']))) {
        throw new RuntimeException('Worker failed without result: '.$p->getOutput().' '.$p->getErrorOutput());
    }
    out(['worker_result' => $last, 'exit' => $p->getExitCode()]);

    return $last;
}
function stopWorkers(array $processes): void
{
    foreach ($processes as $p) {
        if ($p->isRunning()) {
            $p->stop(0.5);
        }
    }
}
function publicationCount(array $f): int
{
    return B4wCompanyPublication::query()->where('organization_id', $f['org'])->where('plan_id', $f['plan'])->where('year', $f['year'])->count();
}
function denied(array $r): bool
{
    return ($r['exception'] ?? null) === AuthorizationException::class;
}
function stale(array $r): bool
{
    return ($r['exception'] ?? null) === ValidationException::class;
}

check(! Organization::query()->exists(), 'Use an empty migrated database.');
$parent = (int) DB::scalar('select pg_backend_pid()');
$tests = 0;
foreach (['memberships', 'users', 'role_assignments', 'role_permissions'] as $table) {
    $f = fixture();
    $workers = [];
    try {
        $id = match ($table) {
            'memberships' => $f['member'],'users' => $f['user'],'role_assignments' => $f['assignment'],'role_permissions' => $f['pivot']
        };
        DB::beginTransaction();
        DB::table($table)->where('id', $id)->lockForUpdate()->first();
        $workers[] = $p = startWorker($f);
        blocked($p, $parent);
        match ($table) {
            'memberships' => DB::table($table)->where('id', $id)->update(['status' => 'suspended']),
            'users' => DB::table($table)->where('id', $id)->update(['email_verified_at' => null]),
            'role_assignments' => DB::table($table)->where('id', $id)->update(['ends' => now()->subMinute()]),
            'role_permissions' => DB::table($table)->where('id', $id)->delete(),
        };
        DB::commit();
        $r = finish($p);
        check(denied($r) && publicationCount($f) === 0, "Revocation while blocked did not deny: $table");
        out(['pass' => "revoke_$table"]);
        $tests++;
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        stopWorkers($workers);
    }
}

$f = fixture();
$workers = [];
try {
    DB::beginTransaction();
    DB::table('strategic_plans')->where('id', $f['plan'])->lockForUpdate()->first();
    $workers[] = $a = startWorker($f);
    $workers[] = $b = startWorker($f);
    blocked($a, $parent);
    $apid = workerPid($a);
    $bpid = workerPid($b);
    // A second waiter may be soft-blocked behind the first tuple-lock waiter.
    waitUntil(fn () => (int) DB::scalar('select case when ?::int = any(pg_blocking_pids(?::int)) or ?::int = any(pg_blocking_pids(?::int)) then 1 else 0 end', [$parent, $bpid, $apid, $bpid]) === 1, 'second publisher lock queue');
    out(['blocked_pid' => $bpid, 'possible_blockers' => [$parent, $apid]]);
    DB::commit();
    $ar = finish($a);
    $br = finish($b);
    check((isset($ar['published']) && stale($br)) || (isset($br['published']) && stale($ar)), 'Expected one winner and one stale publisher.');
    check(publicationCount($f) === 1, 'Exactly one publication expected.');
    out(['pass' => 'concurrent_publishers']);
    $tests++;
} finally {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    stopWorkers($workers);
}

$f = fixture();
$workers = [];
try {
    DB::beginTransaction();
    DB::table('strategic_plans')->where('id', $f['plan'])->lockForUpdate()->first();
    $workers[] = $p = startWorker($f);
    blocked($p, $parent);
    $org = Organization::query()->findOrFail($f['org']);
    $owner = Membership::query()->findOrFail($f['owner']);
    $new = app(B4wCompanyPlans::class)->record($org, $owner, $f['plan'], $f['year'], $f['version'], $f['rules']);
    DB::commit();
    $r = finish($p);
    check($new !== $f['version'] && stale($r) && publicationCount($f) === 0, 'Publisher did not reject newer rules.');
    out(['pass' => 'rules_update_while_waiting']);
    $tests++;
} finally {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    stopWorkers($workers);
}

$f = fixture();
$workers = [];
$barrier = sys_get_temp_dir().'/b4w-race-'.bin2hex(random_bytes(10));
try {
    $workers[] = $p = startWorker($f + ['barrier' => $barrier]);
    $pid = workerPid($p);
    waitUntil(fn () => findEvent($p, 'barrier'), 'measurement count barrier', 8);
    $workers[] = $revoker = startWorker($f + ['operation' => 'revoke']);
    blocked($revoker, $pid);
    // The publisher has acquired its positive authority witness and its MVCC
    // snapshot. Update a measurement (not the locked permission) while paused.
    DB::table('measurements')->where('id', $f['measurements'][2])->update(['actual' => '100', 'updated_at' => now()]);
    touch($barrier);
    $r = finish($p);
    $rev = finish($revoker);
    check(isset($r['published']) && ($rev['revoked'] ?? false), 'Publication/revocation ordering failed.');
    $pub = B4wCompanyPublication::query()->findOrFail($r['published']);
    check($pub->snapshot['score']['score'] === '50.00', 'Evidence snapshot mixed concurrent update.');
    check($pub->snapshot['basis'][$f['metrics'][2]]['observations'][0]['value'] === '12.500000', 'Frozen evidence unexpectedly changed.');
    check((string) Measurement::query()->findOrFail($f['measurements'][2])->actual === '100.000000', 'Concurrent update not committed.');
    check(! str_contains(json_encode($pub->snapshot, JSON_THROW_ON_ERROR), 'Private source narrative'), 'Private narrative leaked.');
    $workers[] = $later = startWorker($f + ['previous' => $r['published']]);
    check(denied(finish($later)) && publicationCount($f) === 1, 'Revoked manager could publish again.');
    out(['pass' => 'snapshot_and_positive_witness', 'score' => $pub->snapshot['score']['score'], 'current_purpose' => '100.000000']);
    $tests++;
} finally {
    touch($barrier);
    stopWorkers($workers);
    @unlink($barrier);
}
$f = fixture();
$workers = [];
try {
    $org = Organization::query()->findOrFail($f['org']);
    $owner = Membership::query()->findOrFail($f['owner']);
    $member = Membership::query()->findOrFail($f['member']);
    $f['version'] = app(B4wCompanyPlans::class)->record($org, $owner, $f['plan'], $f['year'], $f['version'], $f['rules'], ['method' => B4wFivePointPresentation::METHOD, 'thresholds' => ['1', '2', '3', '4']]);
    $f['review_token'] = app(PrepareB4wCompanyReview::class)->handle($org, $member, $f['plan'], $f['year'])['token'];
    DB::beginTransaction();
    DB::table('strategic_plans')->where('id', $f['plan'])->lockForUpdate()->first();
    $workers[] = $a = startWorker($f);
    $workers[] = $b = startWorker($f);
    blocked($a, $parent);
    $apid = workerPid($a);
    $bpid = workerPid($b);
    waitUntil(fn () => (int) DB::scalar('select case when ?::int = any(pg_blocking_pids(?::int)) or ?::int = any(pg_blocking_pids(?::int)) then 1 else 0 end', [$parent, $bpid, $apid, $bpid]) === 1, 'same-token second publisher lock queue');
    DB::commit();
    $ar = finish($a);
    $br = finish($b);
    check((isset($ar['published']) && stale($br)) || (isset($br['published']) && stale($ar)), 'Expected one winner and one stale reviewed publisher.');
    check(publicationCount($f) === 1, 'Exactly one reviewed publication expected.');
    out(['pass' => 'same_review_token_concurrent_publishers']);
    $tests++;
} finally {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    stopWorkers($workers);
}
out(['completed' => $tests, 'database' => $database]);
