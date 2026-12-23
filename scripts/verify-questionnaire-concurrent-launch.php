<?php

// Run only after migrating a disposable, empty workspace_p5e_test database.
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Access\Models\Location;
use Modules\People\Models\Employee;
use Modules\Performance\Actions\ConfirmQuestionnaireRoster;
use Modules\Performance\Actions\CreateQuestionnaireCycle;
use Modules\Performance\Actions\LaunchReviewQuestionnaire;
use Modules\Performance\Actions\PublishReviewTemplate;
use Modules\Performance\Actions\SaveReviewTemplateDraft;
use Modules\Performance\Services\QuestionnaireRosterPreview;
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || DB::getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'workspace_p5e_test') {
    throw new RuntimeException('Requires the disposable workspace_p5e_test PostgreSQL database.');
}

if (($argv[1] ?? '') === 'worker') {
    [$name, $org, $actor, $cycle, $roster, $version] = array_slice($argv, 2);
    DB::select('select set_config(?, ?, false)', ['application_name', $name]);
    try {
        $id = app(LaunchReviewQuestionnaire::class)->handle(Organization::findOrFail((int) $org), Membership::findOrFail((int) $actor), (int) $cycle, (int) $roster, (int) $version);
        echo json_encode(['launch_id' => $id], JSON_THROW_ON_ERROR);
    } catch (ValidationException $error) {
        echo json_encode(['validation' => $error->errors()], JSON_THROW_ON_ERROR);
    }
    exit;
}

if (Organization::query()->exists()) {
    throw new RuntimeException('Requires an empty migrated test database.');
}

$org = app(BootstrapOrganization::class)->handle(User::factory()->create(), 'Concurrency test', 'p5e-concurrency', 'XOF');
$actor = Membership::query()->where('organization_id', $org->id)->firstOrFail();
$location = Location::create(['organization_id' => $org->id, 'name' => 'Synthetic HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
$person = Employee::create(['organization_id' => $org->id, 'staff_no' => 'QA-1', 'legal_name' => 'Synthetic Reviewer', 'member_id' => $actor->id, 'location_id' => $location->id, 'hired_on' => now()->toDateString()]);
$today = now()->toDateString();
$freeze = function (string $name) use ($org, $actor, $person, $today): array {
    $definition = [
        'schema_version' => 1, 'name' => ['en' => $name],
        'reviewers' => [['role' => 'self', 'performance' => '100', 'development' => '0']],
        'sections' => [['key' => 'result', 'axis' => 'performance', 'label' => ['en' => 'Result'], 'weight' => '100', 'questions' => [
            ['key' => 'evidence', 'type' => 'short_text', 'label' => ['en' => 'Evidence'], 'pillar' => 'purpose', 'required' => true, 'weight' => '100', 'na_policy' => 'not_allowed', 'scoring' => 'rubric', 'rubric' => [['key' => 'needs', 'label' => ['en' => 'Needs support'], 'score' => '0'], ['key' => 'meets', 'label' => ['en' => 'Meets expectations'], 'score' => '100']]],
        ]]],
    ];
    $template = app(SaveReviewTemplateDraft::class)->handle($org, $actor, null, 0, $definition);
    $version = app(PublishReviewTemplate::class)->handle($org, $actor, $template->id, 1);
    $preview = app(QuestionnaireRosterPreview::class)->handle($org, $actor, $version->id, $today, 'individual', $person->id, false, 'individual');
    $roster = app(ConfirmQuestionnaireRoster::class)->handle($org, $actor, $version->id, $today, 'individual', $person->id, false, 'individual', $preview['fingerprint'], null, ['employee:'.$person->id => []]);

    return [$roster, $version->id];
};
$left = $freeze('First questionnaire');
$right = $freeze('Second questionnaire');
foreach (['repeat' => [$left, $left], 'competing' => [$left, $right]] as $case => $inputs) {
    $cycle = app(CreateQuestionnaireCycle::class)->handle($org, $actor, ['name' => $case, 'starts' => $today, 'ends' => $today]);
    $workers = [];
    $observed = false;
    DB::beginTransaction();
    try {
        DB::table('review_cycles')->where('id', $cycle->id)->lockForUpdate()->first();
        foreach ($inputs as $index => [$roster, $version]) {
            $workers[] = new Process([PHP_BINARY, __FILE__, 'worker', 'p5e-'.$case.'-'.$index, (string) $org->id, (string) $actor->id, (string) $cycle->id, (string) $roster, (string) $version], dirname(__DIR__), timeout: 12);
        }
        foreach ($workers as $worker) {
            $worker->start();
        }
        $deadline = microtime(true) + 6;
        do {
            DB::select('select pg_stat_clear_snapshot()');
            $observations = DB::select("select application_name from pg_stat_activity where application_name like ? and wait_event_type = 'Lock' and datname = current_database()", ['p5e-'.$case.'-%']);
            $observed = count($observations) === 2;
            if (! $observed) {
                usleep(25000);
            }
        } while (! $observed && microtime(true) < $deadline);
    } finally {
        DB::rollBack();
    }

    $results = [];
    foreach ($workers as $worker) {
        if ($worker->wait() !== 0) {
            throw new RuntimeException($worker->getErrorOutput().$worker->getOutput());
        }
        $results[] = json_decode($worker->getOutput(), true, 512, JSON_THROW_ON_ERROR);
    }
    $launches = DB::table('review_questionnaire_launches')->where('cycle_id', $cycle->id)->count();
    $targets = DB::table('review_questionnaire_targets')->where('cycle_id', $cycle->id)->count();
    $assignments = DB::table('review_questionnaire_assignments as a')->join('review_questionnaire_targets as t', 't.id', '=', 'a.target_id')->where('t.cycle_id', $cycle->id)->count();
    $ids = array_column($results, 'launch_id');
    $valid = $case === 'repeat' ? count($ids) === 2 && count(array_unique($ids)) === 1
        : count($ids) === 1 && count(array_filter($results, static fn (array $r): bool => in_array('A subject already has a review in this cycle.', $r['validation']['launch'] ?? [], true))) === 1;
    if (! $observed || ! $valid || $launches !== 1 || $targets !== 1 || $assignments !== 1) {
        throw new RuntimeException(json_encode(compact('case', 'observed', 'results', 'launches', 'targets', 'assignments'), JSON_THROW_ON_ERROR));
    }
    echo json_encode(compact('case', 'observed', 'results', 'launches', 'targets', 'assignments'), JSON_THROW_ON_ERROR).PHP_EOL;
}
