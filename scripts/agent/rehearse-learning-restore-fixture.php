<?php

use App\Contracts\Learning\ClientLearning;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Learning\Actions\CreateCurriculumNode;
use Modules\Learning\Actions\CreateLearningOffering;
use Modules\Learning\Actions\DecideLearningRegistration;
use Modules\Learning\Actions\OpenLearningOffering;
use Modules\Learning\Actions\PublishCurriculumRelease;
use Modules\Learning\Actions\PublishLearningAssessment;
use Modules\Learning\Actions\RequestLearningRegistration;
use Modules\Learning\Actions\ReviewCurriculumTranslation;
use Modules\Learning\Actions\SaveCurriculumTranslation;
use Modules\Learning\Actions\SaveLearningAssessment;
use Modules\Learning\Actions\StartLearningAttempt;
use Modules\Learning\Actions\SubmitLearningAttempt;
use Modules\Learning\Models\LearningCredential;
use Modules\Learning\Models\LearningGrant;
use Modules\Learning\Services\AttemptEvidence;
use Modules\Learning\Services\CredentialDirectory;

// Synthetic restore fixture only. Do not run against development or production.
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = config('database.connections.pgsql.database');
$storage = storage_path();
if (! $app->environment('testing') || config('database.default') !== 'pgsql' || config('database.connections.pgsql.host') !== '127.0.0.1'
    || ! is_string($db) || ! preg_match('/^workspace_learning_restore_qa_[a-f0-9]{8}_(source|target)$/D', $db)
    || DB::scalar('select current_database()') !== $db || config('mail.default') !== 'array' || config('queue.default') !== 'sync'
    || ! preg_match('~^/tmp/workspace-learning-restore-qa-[a-f0-9]{8}/(source|target)-storage$~D', $storage)
    || config('filesystems.disks.local.root') !== $storage.'/app/private' || config('filesystems.disks.public.root') !== $storage.'/app/public') {
    throw new RuntimeException('Expected isolated synthetic database and storage.');
}
$mode = $argv[1] ?? '';
$org = Organization::query()->where('slug', 'elcomware-studio')->sole();
$owner = User::query()->where('email', 'test@example.com')->sole();
$actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
if ($mode === 'init-evidence') {
    if (! str_ends_with($db, '_source') || DB::table('learning_attempt_evidence')->exists()) {
        throw new RuntimeException('Expected fresh synthetic evidence setup.');
    }
    $learner = User::query()->where('email', 'client@lome-academy.example')->sole();
    $parent = null;
    $root = null;
    $node = null;
    foreach (['course', 'module', 'unit', 'lesson'] as $kind) {
        $node = app(CreateCurriculumNode::class)->handle($org, $actor, $parent, $kind, 'en');
        $row = app(SaveCurriculumTranslation::class)->handle($org, $actor, $node->id, 'en', 0, 'Recovery '.$kind, 'Synthetic restore evidence.');
        app(ReviewCurriculumTranslation::class)->handle($org, $actor, $node->id, 'en', $row->revision);
        $parent = $node->id;
        if ($kind === 'course') {
            $root = $node->id;
        }
    }
    if ($root === null || $node === null) {
        throw new RuntimeException('Synthetic curriculum missing.');
    }
    $release = app(PublishCurriculumRelease::class)->handle($org, $actor, $root, ['en'], 0);
    $definition = [
        'titles' => ['en' => 'Restore evidence'], 'instructions' => ['en' => 'Upload the synthetic file.'], 'kind' => 'formative', 'max_attempts' => 1, 'time_limit_minutes' => null, 'pass_threshold' => null, 'feedback' => 'reviewed',
        'sections' => [['id' => 's1', 'weight' => 10000, 'titles' => ['en' => 'Evidence'], 'questions' => [['id' => 'q1', 'type' => 'file', 'weight' => 10000, 'prompts' => ['en' => 'Upload the file'], 'choices' => [], 'correct' => [], 'rubric' => [['id' => 'r1', 'weight' => 10000, 'labels' => ['en' => 'Quality']]]]]]],
    ];
    $draft = app(SaveLearningAssessment::class)->handle($org, $actor, $release->id, $node->id, null, 0, $definition);
    $version = app(PublishLearningAssessment::class)->handle($org, $actor, $draft->id, $draft->revision);
    $offering = app(CreateLearningOffering::class)->handle($org, $actor, $release->id, $root, 'en', 'self_paced', null, null, null);
    app(OpenLearningOffering::class)->handle($org, $actor, $offering->id);
    $registration = app(RequestLearningRegistration::class)->handle($learner, $offering->public_key);
    $grant = app(DecideLearningRegistration::class)->handle($org, $actor, $registration->id, 'approve', null);
    $attempt = app(StartLearningAttempt::class)->handle($learner, $grant->id, $version->id, 'en');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aK7cAAAAASUVORK5CYII=');
    $file = app(AttemptEvidence::class)->upload($learner, $grant->id, $version->id, $attempt->id, 'q1', UploadedFile::fake()->createWithContent('synthetic.png', $png));
    if ($file === null) {
        throw new RuntimeException('Synthetic file upload failed.');
    }
    app(SubmitLearningAttempt::class)->handle($learner, $grant->id, $attempt->id, ['q1' => $file['key']]);
    echo "Synthetic evidence stored and submitted.\n";
    exit;
}
if ($mode === 'probe-missing') {
    if (! str_ends_with($db, '_target')) {
        throw new RuntimeException('Probe the disposable restored target only.');
    }
    $credential = LearningCredential::query()->where('organization_id', $org->id)->where('state', 'ready')->firstOrFail();
    $key = $credential->storage_key;
    $disk = Storage::disk('local');
    if ($key === null || ! $disk->exists($key) || $disk->exists($key.'.qa-hold') || ! $disk->move($key, $key.'.qa-hold')) {
        throw new RuntimeException('Synthetic probe setup failed.');
    }
    try {
        if (Artisan::call('learning:artifact-audit', ['--org' => (string) $org->id]) !== 1 || ! str_contains(Artisan::output(), 'Credentials missing: 1')
            || app(CredentialDirectory::class)->verify($credential->reference)['status'] !== 'unavailable') {
            throw new RuntimeException('Missing-artifact probe failed.');
        }
    } finally {
        if (! $disk->move($key.'.qa-hold', $key)) {
            throw new RuntimeException('Restore the disposable synthetic file.');
        }
    }
    if (Artisan::call('learning:artifact-audit', ['--org' => (string) $org->id]) !== 0) {
        throw new RuntimeException('Recovered artifact audit failed.');
    }
    echo "Missing certificate detected and synthetic target file restored.\n";
    exit;
}
if ($mode !== 'snapshot') {
    throw new RuntimeException('Usage: init-evidence, snapshot or probe-missing');
}
if (Artisan::call('learning:artifact-audit', ['--org' => (string) $org->id]) !== 0) {
    throw new RuntimeException('Artifact audit failed.');
}
$integrity = trim(Artisan::output());
$tables = [
    'learning_curriculum_nodes', 'learning_curriculum_translations', 'learning_curriculum_releases', 'learning_offerings', 'learning_registrations', 'learning_grants', 'learning_grant_events', 'learning_progress', 'learning_assessments', 'learning_assessment_versions', 'learning_attempts', 'learning_attempt_evidence', 'learning_grade_corrections', 'learning_completion_policies', 'learning_completion_records', 'learning_credentials', 'learning_credential_events', 'learning_lesson_notes', 'learning_sessions', 'learning_session_attendance',
];
$counts = [];
$records = [];
foreach ($tables as $table) {
    $rows = DB::table($table)->where('organization_id', $org->id)->orderBy('id')->get();
    $counts[$table] = $rows->count();
    $records[$table] = hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
}
$files = [];
foreach (['local', 'public'] as $disk) {
    foreach (Storage::disk($disk)->allFiles() as $path) {
        $hash = hash_file('sha256', Storage::disk($disk)->path($path));
        if ($hash === false) {
            throw new RuntimeException('Stored synthetic file unavailable.');
        }
        $files[$disk.':'.$path] = $hash;
    }
}
ksort($files);
$credential = LearningCredential::query()->where('organization_id', $org->id)->where('state', 'ready')->firstOrFail();
if (app(CredentialDirectory::class)->verify($credential->reference)['status'] !== 'valid' || $counts['learning_attempt_evidence'] < 1 || $counts['learning_lesson_notes'] < 1 || $counts['learning_grants'] < 1) {
    throw new RuntimeException('Expected verified credential and populated learning fixture.');
}
$grant = LearningGrant::query()->where('organization_id', $org->id)->where('state', 'active')->orderBy('id')->firstOrFail();
$learner = User::query()->whereKey($grant->user_id)->firstOrFail();
if (app(ClientLearning::class)->course($learner, $grant->id, null, null) === null) {
    throw new RuntimeException('Restored learner grant unavailable.');
}
// Only aggregate counts and fingerprints, not names, identities, answers or paths.
echo json_encode(['counts' => $counts, 'record_digest' => hash('sha256', json_encode($records, JSON_THROW_ON_ERROR)), 'storage_files' => count($files), 'storage_digest' => hash('sha256', json_encode($files, JSON_THROW_ON_ERROR)), 'artifact_audit' => $integrity], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n";
