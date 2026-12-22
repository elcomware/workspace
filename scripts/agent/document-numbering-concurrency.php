<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Modules\Documents\Actions\CreateDocument;
use Modules\Documents\Models\Document;

if ($argc < 4) {
    exit(2);
}
[$script, $repo, $mode, $slug] = $argv;
if (! preg_match('/^m1-doc-qa-[a-f0-9]{12}$/D', $slug) || getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== 'elcomware_freshcheck') {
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
    app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Synthetic document numbering proof', $slug);
    echo "created\n";
    exit;
}
$org = Organization::query()->where('slug', $slug)->sole();
$actor = $org->memberships()->firstOrFail();
$create = fn () => app(CreateDocument::class)->handle($org, $actor, ['template_id' => null, 'project_id' => null, 'account_id' => null, 'kind' => 'Letter', 'title' => 'Synthetic concurrency', 'content' => ['reference' => 'SAMPLE-PRINT']]);
if ($mode === 'workers') {
    $count = (int) ($argv[4] ?? 0);
    if ($count < 1 || $count > 10) {
        exit(6);
    }
    for ($i = 0; $i < $count; $i++) {
        echo $create()->internal_reference.PHP_EOL;
    }
} elseif ($mode === 'rollback') {
    $reserved = null;
    try {
        DB::transaction(function () use ($create, &$reserved) {
            $reserved = $create()->internal_reference;
            throw new RuntimeException('synthetic rollback');
        });
    } catch (RuntimeException $e) {
        if ($e->getMessage() !== 'synthetic rollback') {
            throw $e;
        }
    }
    $next = $create()->internal_reference;
    echo json_encode(['reserved' => $reserved, 'next' => $next]).PHP_EOL;
} elseif ($mode === 'check') {
    echo json_encode(['documents' => Document::query()->where('organization_id', $org->id)->count(), 'versions' => DB::table('document_versions')->where('organization_id', $org->id)->count()]).PHP_EOL;
} else {
    exit(7);
}
