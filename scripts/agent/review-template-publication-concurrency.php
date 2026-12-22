<?php

use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Performance\Actions\PublishReviewTemplate;
use Modules\Performance\Actions\SaveReviewTemplateDraft;
use Modules\Performance\Models\ReviewTemplate;
use Modules\Performance\Models\ReviewTemplateVersion;

if ($argc < 4) {
    exit(2);
}
[$script, $repo, $mode, $slug] = $argv;
if (! preg_match('/^p2-template-qa-[a-f0-9]{12}$/D', $slug) || getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== 'elcomware_freshcheck') {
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
    $org = app(OrganizationProvisioning::class)->bootstrap(User::factory()->create(), 'Synthetic template publication proof', $slug);
    $definition = [
        'schema_version' => 1,
        'name' => ['en' => 'Synthetic qualitative feedback'],
        'reviewers' => [['role' => 'manager', 'performance' => '0', 'development' => '0']],
        'sections' => [['key' => 'feedback', 'axis' => 'performance', 'label' => ['en' => 'Feedback'], 'weight' => '0', 'questions' => [
            ['key' => 'comment', 'type' => 'rich_text', 'label' => ['en' => 'Comment'], 'required' => false, 'weight' => '0', 'na_policy' => 'not_allowed', 'scoring' => 'qualitative'],
        ]]],
    ];
    $draft = app(SaveReviewTemplateDraft::class)->handle($org, $org->memberships()->firstOrFail(), null, 0, $definition);
    echo json_encode(['id' => $draft->id, 'revision' => $draft->draft_revision]).PHP_EOL;
    exit;
}
$org = Organization::query()->where('slug', $slug)->sole();
$actor = $org->memberships()->firstOrFail();
$template = ReviewTemplate::query()->where('organization_id', $org->id)->sole();
if ($mode === 'worker') {
    $start = (float) ($argv[4] ?? 0);
    while (microtime(true) < $start) {
        usleep(1000);
    }
    try {
        $version = app(PublishReviewTemplate::class)->handle($org, $actor, $template->id, 1);
        echo json_encode(['status' => 'published', 'version' => $version->version]).PHP_EOL;
    } catch (ValidationException) {
        echo json_encode(['status' => 'stale']).PHP_EOL;
    }
} elseif ($mode === 'check') {
    echo json_encode([
        'versions' => ReviewTemplateVersion::query()->where('organization_id', $org->id)->count(),
        'audits' => DB::table('audit_events')->where('organization_id', $org->id)->where('action', 'performance.template_published')->count(),
        'draft_revision' => $template->draft_revision,
        'draft_cleared' => $template->draft_definition === null,
    ]).PHP_EOL;
} else {
    exit(6);
}
