<?php

declare(strict_types=1);

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Finance\Services\OrderDisputeCases;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function ensure(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

$database = (string) DB::scalar('select current_database()');
ensure($app->environment('testing') && DB::getDriverName() === 'pgsql' && $database === getenv('C5_RELEASE_RACE_DB') && preg_match('/^c5_release_race_[a-z0-9_]+$/D', $database) === 1, 'A disposable testing PostgreSQL database c5_release_race_* is required.');
Carbon::setTestNow('2026-06-10 00:00:00');

if (($argv[1] ?? '') === 'worker') {
    $args = json_decode($argv[2], true, 512, JSON_THROW_ON_ERROR);
    DB::statement("SET application_name = 'c5-release-race-worker'");
    echo json_encode(['pid' => DB::scalar('select pg_backend_pid()')], JSON_THROW_ON_ERROR).PHP_EOL;
    flush();
    try {
        $org = Organization::findOrFail($args['org']);
        $actor = Membership::findOrFail($args['actor']);
        $service = app(OrderDisputeCases::class);
        $result = $args['operation'] === 'request'
            ? $service->requestRelease($org, $actor, $args['case'], $args['reviewer'], $args['uuid'], 'evidence_reconciled')
            : $service->decideRelease($org, $actor, $args['release'], $args['binding'], 'approved');
        echo json_encode(['id' => $result->id], JSON_THROW_ON_ERROR).PHP_EOL;
        exit(0);
    } catch (ValidationException) {
        echo json_encode(['denied' => true], JSON_THROW_ON_ERROR).PHP_EOL;
        exit(2);
    }
}

throw new RuntimeException('Run the guarded OrderDisputeReleaseRaceTest to coordinate workers.');
