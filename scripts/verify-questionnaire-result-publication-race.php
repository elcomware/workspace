<?php

// Run only after migrating a disposable, empty workspace_p6b4_test PostgreSQL database.
use App\Contracts\Access\OrganizationProvisioning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Access\Models\Location;
use Modules\People\Models\Employee;
use Modules\Performance\Actions\ConfirmQuestionnaireRoster;
use Modules\Performance\Actions\CreateQuestionnaireCycle;
use Modules\Performance\Actions\LaunchReviewQuestionnaire;
use Modules\Performance\Actions\PublishQuestionnaireResult;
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

if (! $app->environment('testing') || DB::getDriverName() !== 'pgsql' || DB::connection()->getDatabaseName() !== 'workspace_p6b4_test') {
    throw new RuntimeException('Requires the disposable workspace_p6b4_test PostgreSQL database.');
}
$app->setLocale('en');

if (($argv[1] ?? '') === 'worker') {
    [$name, $orgId, $memberId, $targetId, $snapshotId, $priorId] = array_slice($argv, 2);
    DB::select('select set_config(?, ?, false)', ['application_name', $name]);
    try {
        $published = app(PublishQuestionnaireResult::class)->handle(Organization::findOrFail((int) $orgId), Membership::findOrFail((int) $memberId), (int) $targetId, (int) $snapshotId, $priorId === 'none' ? null : (int) $priorId, true, 'Synthetic reviewed publication');
        echo json_encode(['id' => $published->id, 'version' => $published->version], JSON_THROW_ON_ERROR);
    } catch (ValidationException $e) {
        echo json_encode(['stale' => $e->errors()], JSON_THROW_ON_ERROR);
    } catch (AuthorizationException) {
        echo json_encode(['denied' => true], JSON_THROW_ON_ERROR);
    }
    exit;
}
if (Organization::query()->exists()) {
    throw new RuntimeException('Requires an empty migrated test database.');
}

$provision = app(OrganizationProvisioning::class);
$org = $provision->bootstrap(User::factory()->create(), 'Synthetic moderation', 'p6b4-concurrency', 'XOF');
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
$moderator = app(RecordQuestionnaireModerationSnapshot::class);
$snapshot = $moderator->handle($org, $owner, $target, $policy->id, null, ['self' => $submission], ['self' => ['evidence' => 'steady']], 'Reviewed');
$worker = fn ($name, $actor, $moderation, $prior) => new Process([PHP_BINARY, __FILE__, 'worker', $name, (string) $org->id, (string) $actor->id, (string) $target, (string) $moderation, $prior === null ? 'none' : (string) $prior], dirname(__DIR__), timeout: 20);
$wait = function (string $prefix, int $expected): bool {
    $until = microtime(true) + 8;
    do {
        DB::select('select pg_stat_clear_snapshot()');
        $rows = DB::select("select distinct activity.application_name from pg_stat_activity as activity where activity.application_name like ? and activity.datname = current_database() and activity.wait_event_type = 'Lock'", [$prefix.'%']);
        if (count($rows) === $expected) {
            return true;
        }
        usleep(25000);
    } while (microtime(true) < $until);

    return false;
};
$decode = function (Process $p): array {
    if ($p->wait() !== 0) {
        throw new RuntimeException($p->getErrorOutput().$p->getOutput());
    }

    return json_decode($p->getOutput(), true, 512, JSON_THROW_ON_ERROR);
};
$children = [];
try {
    DB::beginTransaction();
    DB::table('review_cycles')->where('id', $cycle->id)->lockForUpdate()->firstOrFail();
    $children[] = $a = $worker('p6b4-first-a', $owner, $snapshot->id, null);
    $children[] = $b = $worker('p6b4-first-b', $other, $snapshot->id, null);
    $a->start();
    $b->start();
    $blocked = $wait('p6b4-first-', 2);
    DB::commit();
    $r = [$decode($a), $decode($b)];
    $winner = array_values(array_filter($r, fn ($v) => isset($v['id'])));
    $stale = array_values(array_filter($r, fn ($v) => isset($v['stale'])));
    if (! $blocked || count($winner) !== 1 || count($stale) !== 1 || DB::table('questionnaire_result_publications')->count() !== 1) {
        throw new RuntimeException('Expected two real blocked publishers and one winner/one stale.');
    }
    echo "First publication: two real blocked workers, one winner, one stale.\n";
    $next = $moderator->handle($org, $owner, $target, $policy->id, $snapshot->id, ['self' => $submission], ['self' => ['evidence' => 'early']], 'Corrected');
    $assignmentGrant = DB::table('role_assignments')->where('organization_id', $org->id)->where('member_id', $other->id)->whereNull('ends')->firstOrFail();
    DB::beginTransaction();
    DB::table('role_assignments')->where('id', $assignmentGrant->id)->lockForUpdate()->firstOrFail();
    $children[] = $c = $worker('p6b4-revoke', $other, $next->id, $winner[0]['id']);
    $c->start();
    $blocked = $wait('p6b4-revoke', 1);
    DB::table('role_assignments')->where('id', $assignmentGrant->id)->update(['ends' => now()->subMinute()]);
    DB::commit();
    $result = $decode($c);
    if (! $blocked || ! isset($result['denied']) || DB::table('questionnaire_result_publications')->count() !== 1) {
        throw new RuntimeException('Expected blocked grant revocation to deny publication.');
    }
    echo "Revoked grant: real wait; correction denied, historical result unchanged.\n";
} finally {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    foreach ($children as $p) {
        if ($p->isRunning()) {
            $p->stop(0);
        }
    }
}
