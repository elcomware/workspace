<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

[$script,$repo,$path,$mode,$locale] = $argv;
$financeReport = preg_match('#^/work/elcomware-studio/finance\?section=reports&view=(?:health|projects|ratios|postings)$#D', $path) === 1;
if (! is_dir($repo) || ! in_array($mode, ['html', 'inertia'], true) || ! in_array($locale, ['en', 'fr'], true) || (! $financeReport && ! preg_match('#^/(?:dashboard(?:\?view=(?:mine|notebook))?|work(?:/elcomware-studio/[a-z0-9/-]+)?(?:\?(?:view|section|tab)=[a-z-]+)?|media|settings/(?:profile|security|appearance))$#D', $path))) {
    exit(2);
}
if (getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== 'elcomware_freshcheck') {
    exit(3);
}
chdir($repo);
require $repo.'/vendor/autoload.php';
$app = require $repo.'/bootstrap/app.php';
$app->make(ConsoleKernel::class)->bootstrap();
$c = config('database.connections.pgsql');
if (! app()->environment('testing') || config('database.default') !== 'pgsql' || ($c['database'] ?? null) !== 'elcomware_freshcheck' || ! in_array($c['host'] ?? null, ['127.0.0.1', 'localhost', '::1'], true) || ! empty($c['url']) || config('cache.default') !== 'array' || config('session.driver') !== 'file' || config('mail.default') !== 'array' || config('queue.default') !== 'sync') {
    fwrite(STDERR, "Unsafe effective configuration; aborted\n");
    exit(4);
}
DB::statement('SET default_transaction_read_only = on');
if (DB::selectOne('select current_database() as name')->name !== 'elcomware_freshcheck') {
    exit(5);
}
$user = User::query()->where('email', 'test@example.com')->sole();
$user->locale = $locale;
$request = Request::create($path, 'GET', [], [], [], ['HTTP_HOST' => 'localhost', 'HTTP_ACCEPT' => $mode === 'inertia' ? 'application/json' : 'text/html']);
$app->instance('request', $request);
Auth::guard('web')->setUser($user);
if ($mode === 'inertia') {
    $request->headers->set('X-Inertia', 'true');
    $request->headers->set('X-Inertia-Version', (string) (new HandleInertiaRequests)->version($request));
}
$count = 0;
$sqlMs = 0.0;
$fingerprints = [];
$active = true;
$secret = random_bytes(32);
DB::listen(static function (QueryExecuted $e) use (&$count, &$sqlMs, &$fingerprints, &$active, $secret) {
    if (! $active) {
        return;
    }$count++;
    $sqlMs += $e->time;
    $key = substr(hash_hmac('sha256', $e->sql, $secret), 0, 16);
    $fingerprints[$key] = ($fingerprints[$key] ?? 0) + 1;
});
$kernel = $app->make(HttpKernel::class);
$before = memory_get_usage(true);
memory_reset_peak_usage();
$start = hrtime(true);
$response = $kernel->handle($request);
$active = false;
$elapsed = (hrtime(true) - $start) / 1e6;
$body = $response->getContent();
$data = $mode === 'inertia' && is_string($body) ? json_decode($body, true) : null;
$props = is_array($data) ? ($data['props'] ?? []) : [];
$propSizes = [];
foreach ($props as $key => $value) {
    $propSizes[$key] = strlen((string) json_encode($value));
}arsort($fingerprints);
arsort($propSizes);
$result = ['path' => $path, 'mode' => $mode, 'locale' => $locale, 'status' => $response->getStatusCode(), 'component' => $data['component'] ?? null, 'queries' => $count, 'sql_ms' => round($sqlMs, 2), 'kernel_ms' => round($elapsed, 2), 'body_bytes' => is_string($body) ? strlen($body) : null, 'peak_delta_bytes' => max(0, memory_get_peak_usage(true) - $before), 'repeated_fingerprint_max' => $fingerprints ? max($fingerprints) : 0, 'prop_sizes' => $propSizes];
if (in_array($data['component'] ?? null, ['finance/index', 'finance/banking', 'finance/invoices', 'finance/books', 'finance/reports', 'finance/income-report'], true)) {
    $result['resolved_section'] = $props['section'] ?? null;
    $result['resolved_report_view'] = $props['data']['reportView'] ?? null;
}
echo json_encode($result, JSON_UNESCAPED_SLASHES).PHP_EOL;
$kernel->terminate($request, $response);
exit($result['status'] === 200 && ($mode !== 'inertia' || is_string($result['component'])) ? 0 : 6);
