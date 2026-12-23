<?php

// Run only after migrating a disposable, empty workspace_p6b2_test PostgreSQL database.
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Location;
use Modules\People\Models\Employee;
use Modules\Performance\Actions\ConfirmQuestionnaireRoster;
use Modules\Performance\Actions\CreateQuestionnaireCycle;
use Modules\Performance\Actions\LaunchReviewQuestionnaire;
use Modules\Performance\Actions\PublishQuestionnaireScoringPolicy;
use Modules\Performance\Actions\PublishReviewTemplate;
use Modules\Performance\Actions\RecordQuestionnaireModerationSnapshot;
use Modules\Performance\Actions\SaveReviewTemplateDraft;
use Modules\Performance\Actions\SubmitReviewQuestionnaire;
use Modules\Performance\Services\QuestionnaireRosterPreview;
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || DB::getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'workspace_p6b2_test') {
    throw new RuntimeException('Requires the disposable workspace_p6b2_test PostgreSQL database.');
}
$app->setLocale('en');

if (($argv[1] ?? '') === 'worker') {
    [$name, $orgId, $memberId, $targetId, $policyId, $previousId, $submissionId, $rubric] = array_slice($argv, 2);
    DB::select('select set_config(?, ?, false)', ['application_name', $name]);
    try {
        $snapshot = app(RecordQuestionnaireModerationSnapshot::class)->handle(
            Organization::findOrFail((int) $orgId),
            Membership::findOrFail((int) $memberId),
            (int) $targetId,
            (int) $policyId,
            $previousId === 'none' ? null : (int) $previousId,
            ['self' => (int) $submissionId],
            ['self' => ['evidence' => $rubric]],
            'Synthetic concurrent moderation',
        );
        echo json_encode(['id' => $snapshot->id, 'version' => $snapshot->version, 'grade' => $snapshot->scoring['grade']], JSON_THROW_ON_ERROR);
    } catch (ValidationException $error) {
        echo json_encode(['validation' => $error->errors()], JSON_THROW_ON_ERROR);
    }

    exit;
}

if (Organization::query()->exists()) {
    throw new RuntimeException('Requires an empty migrated test database.');
}

$provision = app(OrganizationProvisioning::class);
$org = $provision->bootstrap(User::factory()->create(), 'Synthetic moderation', 'p6b2-concurrency', 'XOF');
$owner = Membership::query()->where('organization_id', $org->id)->sole();
$other = $provision->addMember($org, User::factory()->create(), 'Synthetic reviewer two', 'people_officer', $owner);
$location = Location::create(['organization_id' => $org->id, 'name' => 'Synthetic HQ', 'city' => 'Lomé', 'country' => 'TG', 'timezone' => 'UTC']);
$today = now()->toDateString();
$person = Employee::create(['organization_id' => $org->id, 'staff_no' => 'QA-1', 'legal_name' => 'Synthetic employee', 'member_id' => $owner->id, 'location_id' => $location->id, 'hired_on' => $today]);

$definition = [
    'schema_version' => 1, 'name' => ['en' => 'Synthetic moderation'],
    'reviewers' => [['role' => 'self', 'performance' => '100', 'development' => '0']],
    'sections' => [['key' => 'result', 'axis' => 'performance', 'label' => ['en' => 'Result'], 'weight' => '100', 'questions' => [[
        'key' => 'evidence', 'type' => 'short_text', 'label' => ['en' => 'Evidence'], 'pillar' => 'purpose', 'required' => true, 'weight' => '100', 'na_policy' => 'not_allowed', 'scoring' => 'rubric',
        'rubric' => [['key' => 'early', 'label' => ['en' => 'Early'], 'score' => '0'], ['key' => 'steady', 'label' => ['en' => 'Steady'], 'score' => '100']],
    ]]]],
];
$template = app(SaveReviewTemplateDraft::class)->handle($org, $owner, null, 0, $definition);
$version = app(PublishReviewTemplate::class)->handle($org, $owner, $template->id, 1);
$preview = app(QuestionnaireRosterPreview::class)->handle($org, $owner, $version->id, $today, 'individual', $person->id, false, 'individual');
$roster = app(ConfirmQuestionnaireRoster::class)->handle($org, $owner, $version->id, $today, 'individual', $person->id, false, 'individual', $preview['fingerprint'], null, ['employee:'.$person->id => []]);
$cycle = app(CreateQuestionnaireCycle::class)->handle($org, $owner, ['name' => 'Synthetic cycle', 'starts' => $today, 'ends' => $today]);
$launch = app(LaunchReviewQuestionnaire::class)->handle($org, $owner, $cycle->id, $roster, $version->id);
$target = (int) DB::table('review_questionnaire_targets')->where('organization_id', $org->id)->where('launch_id', $launch)->value('id');
$assignment = (int) DB::table('review_questionnaire_assignments')->where('organization_id', $org->id)->where('target_id', $target)->value('id');
$submission = app(SubmitReviewQuestionnaire::class)->handle($org, $owner, $assignment, [['question_key' => 'evidence', 'value' => 'Synthetic review evidence']]);
$policy = app(PublishQuestionnaireScoringPolicy::class)->handle($org, $owner, $cycle->id, $version->id, null, [['key' => 'base', 'minimum' => '0'], ['key' => 'high', 'minimum' => '70']], [], 'Synthetic policy');
$prior = null;
$original = null;
foreach (['first', 'correction'] as $index => $case) {
    $workers = [];
    $observed = false;
    DB::beginTransaction();
    try {
        DB::table('review_cycles')->where('organization_id', $org->id)->where('id', $cycle->id)->lockForUpdate()->firstOrFail();
        foreach ([[$owner, 'early'], [$other, 'steady']] as $workerIndex => [$actor, $rubric]) {
            $workers[] = new Process([
                PHP_BINARY, __FILE__, 'worker', 'p6b2-'.$case.'-'.$workerIndex,
                (string) $org->id, (string) $actor->id, (string) $target, (string) $policy->id,
                $prior === null ? 'none' : (string) $prior, (string) $submission, $rubric,
            ], dirname(__DIR__), timeout: 15);
        }
        foreach ($workers as $worker) {
            $worker->start();
        }
        $deadline = microtime(true) + 8;
        do {
            DB::select('select pg_stat_clear_snapshot()');
            // Both independently connected managers must reach precisely the
            // held cycle lock, not merely queue behind each other.
            $blocked = DB::select("select distinct activity.application_name from pg_stat_activity as activity where activity.application_name like ? and activity.datname = current_database() and (pg_backend_pid() = any(pg_blocking_pids(activity.pid)) or (activity.wait_event_type = 'Lock' and activity.query like '%review_cycles%'))", ['p6b2-'.$case.'-%']);
            $observed = count($blocked) === 2;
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

    $winners = array_values(array_filter($results, static fn (array $row): bool => isset($row['id'])));
    $losers = array_values(array_filter($results, static fn (array $row): bool => in_array('The moderation changed. Refresh before saving.', $row['validation']['moderation'] ?? [], true)));
    $expectedVersion = $index + 1;
    $rows = DB::table('questionnaire_moderation_snapshots')->where('organization_id', $org->id)->where('target_id', $target)->orderBy('version')->get();
    $auditCount = DB::table('audit_events')->where('organization_id', $org->id)->where('action', 'performance.questionnaire.moderation_recorded')->count();
    $record = $rows->last();
    $valid = $observed && count($winners) === 1 && count($losers) === 1 && $rows->count() === $expectedVersion && $auditCount === $expectedVersion
        && $record !== null && (int) $record->id === $winners[0]['id'] && (int) $record->version === $expectedVersion
        && ($record->predecessor_id === null ? null : (int) $record->predecessor_id) === $prior
        && (int) $record->policy_id === $policy->id;
    if (! $valid || ($original !== null && (array) $rows->first() !== $original)) {
        throw new RuntimeException(json_encode(compact('case', 'observed', 'results', 'auditCount'), JSON_THROW_ON_ERROR));
    }
    $original ??= (array) $record;
    $prior = (int) $record->id;
    echo json_encode(['case' => $case, 'bothBlocked' => $observed, 'winners' => count($winners), 'stale' => count($losers), 'version' => $expectedVersion, 'audit' => $auditCount], JSON_THROW_ON_ERROR).PHP_EOL;
}

if (DB::table('review_questionnaire_submissions')->where('organization_id', $org->id)->count() !== 1) {
    throw new RuntimeException('Moderation must not rewrite or add submitted evidence.');
}
