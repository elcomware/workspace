<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Contracts\Numbering\ReferenceNumbers;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

if ($argc < 4) {
    exit(2);
}
[$script,$repo,$mode,$slug] = $argv;
if (! preg_match('/^m1-numbering-[a-f0-9]{12}$/D', $slug) || getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== 'elcomware_freshcheck') {
    exit(3);
}
chdir($repo);
require $repo.'/vendor/autoload.php';
$app = require $repo.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$c = config('database.connections.pgsql');
if (! app()->environment('testing') || config('database.default') !== 'pgsql' || ($c['database'] ?? null) !== 'elcomware_freshcheck' || ! in_array($c['host'] ?? null, ['127.0.0.1', 'localhost', '::1'], true) || ! empty($c['url']) || config('mail.default') !== 'array' || config('queue.default') !== 'sync' || DB::selectOne('select current_database() as name')->name !== 'elcomware_freshcheck') {
    exit(4);
}
if ($mode === 'create') {
    if (Organization::query()->where('slug', $slug)->exists()) {
        exit(5);
    }
    app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Synthetic numbering proof', $slug);
    echo "created\n";
    exit;
}
$org = Organization::query()->where('slug', $slug)->sole();
$number = fn (string $type, string $date, string $scope = '') => app(ReferenceNumbers::class)->next($org->id, $type, $date, null, $scope);
if ($mode === 'workers') {
    $count = (int) ($argv[4] ?? 0);
    $scope = $argv[5] ?? '';
    if ($count < 1 || $count > 10 || ! in_array($scope, ['QA', 'QB'], true)) {
        exit(6);
    }
    for ($i = 0; $i < $count; $i++) {
        echo DB::transaction(fn () => $number('project', '2026-12-22', $scope)).PHP_EOL;
    }
} elseif ($mode === 'rollback') {
    $reserved = null;
    try {
        DB::transaction(function () use ($number, &$reserved) {
            $reserved = $number('project', '2026-12-22', 'QA');
            throw new RuntimeException('synthetic rollback');
        });
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== 'synthetic rollback') {
            throw $e;
        }
    }
    $next = DB::transaction(fn () => $number('project', '2026-12-22', 'QA'));
    echo json_encode(['reserved' => $reserved, 'next' => $next]).PHP_EOL;
} elseif ($mode === 'yearly') {
    $arr = [];
    foreach (['2026-12-31', '2027-01-01', '2026-12-31'] as $date) {
        $arr[] = DB::transaction(fn () => $number('proposal', $date));
    }
    echo json_encode($arr).PHP_EOL;
} else {
    exit(7);
}
