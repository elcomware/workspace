<?php

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Learning\Actions\CreateCurriculumNode;
use Modules\Learning\Actions\CreateLearningOffering;
use Modules\Learning\Actions\DecideLearningRegistration;
use Modules\Learning\Actions\OpenLearningOffering;
use Modules\Learning\Actions\PublishCurriculumRelease;
use Modules\Learning\Actions\RequestLearningRegistration;
use Modules\Learning\Actions\ReviewCurriculumTranslation;
use Modules\Learning\Actions\SaveCurriculumTranslation;

if (getenv('APP_ENV') !== 'testing' || getenv('DB_DATABASE') !== 'elcomware_freshcheck' || ! function_exists('pcntl_fork')) {
    exit(2);
}
require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.default') !== 'pgsql' || DB::selectOne('select current_database() as name')->name !== 'elcomware_freshcheck' || ! in_array(DB::selectOne('select host(inet_server_addr()) as host')->host, ['127.0.0.1', '::1'], true) || ! str_starts_with(DB::selectOne('select current_schema() as name')->name, 'learnseat') || config('mail.default') !== 'array' || config('queue.default') !== 'sync') {
    exit(3);
}
$owner = User::factory()->create();
$org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic seat race', 'learnseat-'.bin2hex(random_bytes(6)));
$actor = Membership::where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
$parent = null;
foreach (['course', 'module', 'unit', 'lesson'] as $kind) {
    $node = app(CreateCurriculumNode::class)->handle($org, $actor, $parent, $kind, 'en');
    $translation = app(SaveCurriculumTranslation::class)->handle($org, $actor, $node->id, 'en', 0, $kind, 'Notes');
    app(ReviewCurriculumTranslation::class)->handle($org, $actor, $node->id, 'en', $translation->revision);
    $parent = $node->id;
    if ($kind === 'course') {
        $root = $node;
    }
}
$release = app(PublishCurriculumRelease::class)->handle($org, $actor, $root->id, ['en'], 0);
$offering = app(CreateLearningOffering::class)->handle($org, $actor, $release->id, $root->id, 'en', 'cohort', 1, now()->subDay(), now()->addDay());
app(OpenLearningOffering::class)->handle($org, $actor, $offering->id);
$registrations = [];
foreach ([1, 2] as $i) {
    $registrations[] = app(RequestLearningRegistration::class)->handle(User::factory()->create(), $offering->public_key)->id;
}
$organizationId = $org->id;
$actorId = $actor->id;
DB::purge();
$start = microtime(true) + 2;
$children = [];
foreach ($registrations as $id) {
    $pid = pcntl_fork();
    if ($pid === -1) {
        exit(4);
    }
    if ($pid === 0) {
        DB::purge();
        while (microtime(true) < $start) {
            usleep(1000);
        }
        try {
            app(DecideLearningRegistration::class)->handle(Organization::findOrFail($organizationId), Membership::findOrFail($actorId), $id, 'approve', null);
            echo json_encode(['worker' => $id, 'result' => 'approved']).PHP_EOL;
            exit(0);
        } catch (ValidationException $e) {
            if (! isset($e->errors()['capacity'])) {
                exit(5);
            }
            echo json_encode(['worker' => $id, 'result' => 'capacity denied']).PHP_EOL;
            exit(0);
        }
    }
    $children[] = $pid;
}
foreach ($children as $pid) {
    pcntl_waitpid($pid, $status);
    if (! pcntl_wifexited($status) || pcntl_wexitstatus($status) !== 0) {
        exit(6);
    }
}
DB::purge();
$approved = DB::table('learning_registrations')->where('organization_id', $organizationId)->where('state', 'approved')->count();
$grants = DB::table('learning_grants')->where('organization_id', $organizationId)->count();
echo json_encode(['approved' => $approved, 'grants' => $grants, 'capacity' => 1]).PHP_EOL;
exit($approved === 1 && $grants === 1 ? 0 : 7);
