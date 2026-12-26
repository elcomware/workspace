<?php

use App\Contracts\Learning\ClientLearningResults;
use App\Contracts\Portal\ClientDocumentCursor;
use App\Contracts\Portal\ClientDocumentKind;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Learning\Actions\ChangeLearningGrant;
use Modules\Learning\Actions\CorrectLearningGrade;
use Modules\Learning\Actions\CreateCurriculumNode;
use Modules\Learning\Actions\CreateLearningOffering;
use Modules\Learning\Actions\DecideLearningRegistration;
use Modules\Learning\Actions\IssueLearningCredential;
use Modules\Learning\Actions\MarkLearningAttempt;
use Modules\Learning\Actions\OpenLearningOffering;
use Modules\Learning\Actions\PublishCurriculumRelease;
use Modules\Learning\Actions\PublishLearningAssessment;
use Modules\Learning\Actions\RecordLearningCompletion;
use Modules\Learning\Actions\ReissueLearningCredential;
use Modules\Learning\Actions\ReleaseLearningGrade;
use Modules\Learning\Actions\RequestLearningRegistration;
use Modules\Learning\Actions\ReviewCurriculumTranslation;
use Modules\Learning\Actions\SaveCurriculumTranslation;
use Modules\Learning\Actions\SaveLearningAssessment;
use Modules\Learning\Actions\SetLearningCompletionPolicy;
use Modules\Learning\Actions\SetLearningFacilitator;
use Modules\Learning\Actions\StartLearningAttempt;
use Modules\Learning\Actions\SubmitLearningAttempt;
use Modules\Learning\Actions\WithdrawLearningCredential;
use Modules\Learning\Jobs\BuildLearningCredential;
use Modules\Learning\Models\LearningAttemptEvidence;
use Modules\Learning\Services\CertificateDesk;
use Modules\Learning\Services\CertificatePdf;
use Modules\Learning\Services\CompletionEvidence;
use Modules\Learning\Services\CredentialDirectory;
use Modules\Learning\Services\LearnerDesk;
use Modules\Learning\Services\LearningDocumentIndex;
use Modules\Learning\Services\LearningPlayer;
use Modules\Learning\Services\LearningRegister;
use Tests\TestCase;

final class LearningAssessmentAttemptTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_version_and_attempt_freeze_language_policy_and_pending_marks(): void
    {
        $this->withoutVite();
        expect(Schema::hasTable('learning_assessment_versions'))->toBeTrue();
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic assessment', 'learning-assess');
        $actor = Membership::where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $parent = null;
        foreach (['course', 'module', 'unit', 'lesson'] as $kind) {
            $node = app(CreateCurriculumNode::class)->handle($org, $actor, $parent, $kind, 'en');
            foreach (['en', 'fr'] as $locale) {
                $row = app(SaveCurriculumTranslation::class)->handle($org, $actor, $node->id, $locale, 0, $kind.' '.$locale, 'Notes');
                app(ReviewCurriculumTranslation::class)->handle($org, $actor, $node->id, $locale, $row->revision);
            }
            $parent = $node->id;
            if ($kind === 'course') {
                $root = $node;
            }
        }
        $release = app(PublishCurriculumRelease::class)->handle($org, $actor, $root->id, ['en', 'fr'], 0);
        $definition = [
            'titles' => ['en' => 'Assessment', 'fr' => 'Évaluation'], 'instructions' => ['en' => 'Answer', 'fr' => 'Répondez'], 'kind' => 'summative', 'max_attempts' => 2, 'time_limit_minutes' => 30, 'pass_threshold' => 7000, 'feedback' => 'reviewed',
            'sections' => [['id' => 'main', 'weight' => 10000, 'titles' => ['en' => 'Questions', 'fr' => 'Questions'], 'questions' => [
                ['id' => 'choice', 'type' => 'single', 'weight' => 5000, 'prompts' => ['en' => 'Select correct', 'fr' => 'Choisir la bonne réponse'], 'choices' => [['id' => 'a', 'labels' => ['en' => 'A', 'fr' => 'A']], ['id' => 'b', 'labels' => ['en' => 'B', 'fr' => 'B']]], 'correct' => ['a'], 'rubric' => []],
                ['id' => 'essay', 'type' => 'rich', 'weight' => 5000, 'prompts' => ['en' => 'Explain', 'fr' => 'Expliquez'], 'choices' => [], 'correct' => [], 'rubric' => [['id' => 'reason', 'weight' => 10000, 'labels' => ['en' => 'Reasoning', 'fr' => 'Raisonnement']]]],
            ]]],
        ];
        $staffPath = "/work/{$org->slug}/learning/assessments";
        $this->actingAs($owner)->get($staffPath.'?root='.$root->id.'&lesson='.$node->id)->assertOk()->assertInertia(fn (Assert $page) => $page->component('learning/assessments')->where('creation.releaseId', $release->id));
        $save = app(SaveLearningAssessment::class);
        $assessment = $save->handle($org, $actor, $release->id, $node->id, null, 0, $definition);
        $this->get($staffPath.'?assessment='.$assessment->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.id', $assessment->id)->where('selected.state', 'draft'));
        $offering = app(CreateLearningOffering::class)->handle($org, $actor, $release->id, $root->id, 'en', 'self_paced', null, null, null);
        expect(fn () => app(OpenLearningOffering::class)->handle($org, $actor, $offering->id))->toThrow(ValidationException::class);
        $this->getJson($staffPath.'/question-bank')->assertOk()->assertJsonPath('total', 0);
        $version = app(PublishLearningAssessment::class)->handle($org, $actor, $assessment->id, $assessment->revision);
        expect($version->definition)->toBe($definition);
        $bankPath = $staffPath.'/question-bank';
        $this->getJson($bankPath)->assertOk()->assertJsonPath('sources.0.id', $version->id)->assertJsonMissingPath('sources.0.definition');
        $this->getJson($bankPath.'?version='.$version->id)->assertOk()->assertJsonPath('questions.0.prompts.fr', 'Choisir la bonne réponse')->assertJsonPath('questions.0.correct.0', 'a');
        $foreignOwner = User::factory()->create();
        $foreign = app(BootstrapOrganization::class)->handle($foreignOwner, 'Other synthetic org', 'different-learning-bank');
        $this->actingAs($foreignOwner)->getJson("/work/{$foreign->slug}/learning/assessments/question-bank?version=".$version->id)->assertNotFound();
        $this->actingAs($owner);

        $fileDefinition = $definition;
        $fileDefinition['kind'] = 'formative';
        $fileDefinition['titles'] = ['en' => 'File evidence', 'fr' => 'Justificatif'];
        $fileDefinition['sections'][0]['questions'] = [['id' => 'evidence', 'type' => 'file', 'weight' => 10000, 'prompts' => ['en' => 'Upload your work', 'fr' => 'Déposez votre travail'], 'choices' => [], 'correct' => [], 'rubric' => [['id' => 'quality', 'weight' => 10000, 'labels' => ['en' => 'Quality', 'fr' => 'Qualité']]]]];
        $fileDraft = $save->handle($org, $actor, $release->id, $node->id, null, 0, $fileDefinition);
        $fileVersion = app(PublishLearningAssessment::class)->handle($org, $actor, $fileDraft->id, $fileDraft->revision);
        app(SetLearningCompletionPolicy::class)->handle($org, $actor, $offering->id, 'summative');
        app(OpenLearningOffering::class)->handle($org, $actor, $offering->id);
        expect(fn () => app(SetLearningCompletionPolicy::class)->handle($org, $actor, $offering->id, 'lessons'))->toThrow(ValidationException::class);
        expect(fn () => $save->handle($org, $actor, $release->id, $node->id, null, 0, $definition))->toThrow(ValidationException::class);
        $learner = User::factory()->create();
        $registration = app(RequestLearningRegistration::class)->handle($learner, $offering->public_key);
        $grant = app(DecideLearningRegistration::class)->handle($org, $actor, $registration->id, 'approve', null);
        $path = '/portal/learning/'.$grant->id.'/assessments/'.$version->id;
        $this->actingAs($learner)->getJson($bankPath.'?version='.$version->id)->assertNotFound();
        $this->get($path.'?locale=fr')->assertOk()->assertInertia(fn (Assert $page) => $page->component('portal/learning-assessment')->where('assessment.locale', 'fr')->where('assessment.attempt', null)->missing('assessment.questions'));
        $start = app(StartLearningAttempt::class);
        Storage::fake('local');
        $fileAttempt = $start->handle($learner, $grant->id, $fileVersion->id, 'en');
        $filePath = '/portal/learning/'.$grant->id.'/assessments/'.$fileVersion->id.'/attempts/'.$fileAttempt->id;
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aK7cAAAAASUVORK5CYII=');
        $upload = $this->postJson($filePath.'/evidence', ['question' => 'evidence', 'file' => UploadedFile::fake()->createWithContent('work.png', $png)])->assertCreated();
        $fileKey = $upload->json('key');
        $this->postJson($filePath.'/evidence', ['question' => 'evidence', 'file' => UploadedFile::fake()->createWithContent('duplicate.png', $png)])->assertCreated()->assertJsonPath('key', $fileKey);
        $this->postJson($filePath.'/evidence', ['question' => 'evidence', 'file' => UploadedFile::fake()->createWithContent('document.txt', 'plain text')])->assertUnprocessable();
        $this->postJson($filePath.'/evidence', ['question' => 'wrong', 'file' => UploadedFile::fake()->createWithContent('work.png', $png)])->assertUnprocessable();
        $staffEvidence = "/work/{$org->slug}/learning/marking/{$fileAttempt->id}/evidence/{$fileKey}";
        $this->actingAs($owner)->get($staffEvidence)->assertNotFound();
        $this->actingAs($learner);
        $this->putJson($filePath.'/draft', ['revision' => 0, 'answers' => ['evidence' => '01AAAAAAAAAAAAAAAAAAAAAAAA']])->assertUnprocessable();
        $this->put($filePath.'/draft', ['revision' => 0, 'answers' => ['evidence' => $fileKey]])->assertRedirect();
        $this->get($filePath.'/evidence/'.$fileKey)->assertOk();
        $this->actingAs(User::factory()->create())->get($filePath.'/evidence/'.$fileKey)->assertNotFound();
        $evidenceArtifact = LearningAttemptEvidence::query()->where('public_key', $fileKey)->sole();
        Storage::disk('local')->put($evidenceArtifact->storage_key, str_repeat('x', strlen($png)));
        $this->actingAs($learner)->postJson($filePath.'/submit', ['answers' => ['evidence' => $fileKey]])->assertUnprocessable();
        $this->get($filePath.'/evidence/'.$fileKey)->assertNotFound();
        expect(Artisan::call('learning:artifact-audit', ['--org' => (string) $org->id]))->toBe(1);
        expect(Artisan::output())->toContain('Evidence corrupt: 1');
        expect(str_contains(Artisan::output(), $evidenceArtifact->storage_key))->toBeFalse();
        Storage::disk('local')->put($evidenceArtifact->storage_key, $png);
        $this->actingAs($learner)->post($filePath.'/submit', ['answers' => ['evidence' => $fileKey]])->assertRedirect();
        $this->postJson($filePath.'/evidence', ['question' => 'evidence', 'file' => UploadedFile::fake()->createWithContent('late.png', $png)])->assertUnprocessable();
        $download = $this->actingAs($owner)->get("/work/{$org->slug}/learning/marking/{$fileAttempt->id}/evidence/{$fileKey}")->assertOk();
        expect($download->streamedContent())->toBe($png);
        $download->assertHeader('Content-Type', 'application/octet-stream')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($foreignOwner)->get("/work/{$foreign->slug}/learning/marking/{$fileAttempt->id}/evidence/{$fileKey}")->assertNotFound();
        $this->actingAs($learner);
        $this->actingAs($learner);

        $attempt = $start->handle($learner, $grant->id, $version->id, 'fr');
        expect($attempt->locale)->toBe('fr')->and($attempt->version_id)->toBe($version->id)
            ->and($start->handle($learner, $grant->id, $version->id, 'en')->id)->toBe($attempt->id);
        $this->get($path.'?locale=en')->assertOk()->assertInertia(fn (Assert $page) => $page->where('assessment.locale', 'fr')->has('assessment.sections', 1)->missing('assessment.sections.0.questions.0.correct'));
        $this->post($path.'/attempts/'.$attempt->id.'/submit', ['answers' => ['essay' => 'private sensitive answer']])->assertRedirect();
        expect(session()->get('_old_input.answers'))->toBeNull();
        $this->put($path.'/attempts/'.$attempt->id.'/draft', ['answers' => ['choice' => ['a']], 'revision' => 0])->assertRedirect();
        $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page->where('assessment.attempt.draftRevision', 1)->where('assessment.attempt.draftAnswers.choice.0', 'a'));
        $this->putJson($path.'/attempts/'.$attempt->id.'/draft', ['answers' => ['essay' => 'Stale text'], 'revision' => 0])->assertUnprocessable();
        $submit = app(SubmitLearningAttempt::class);
        $submitted = $submit->handle($learner, $grant->id, $attempt->id, ['choice' => ['a'], 'essay' => '<b>Explication</b>']);
        expect($submitted->state)->toBe('pending_marking')->and($submitted->score)->toBeNull()->and($submitted->released_at)->toBeNull();
        expect(fn () => $start->handle($learner, $grant->id, $version->id, 'en'))->toThrow(ValidationException::class);
        $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page->where('assessment.attempt.state', 'pending_marking')->missing('assessment.attempt.score'));
        $this->actingAs($owner)->get("/work/{$org->slug}/learning/marking?attempt=".$attempt->id)->assertOk()->assertInertia(fn (Assert $page) => $page->component('learning/marking')->where('selected.id', $attempt->id)->where('selected.questions.1.answer', '<b>Explication</b>'));
        $this->actingAs($learner)->get("/work/{$org->slug}/learning/marking?attempt=".$attempt->id)->assertNotFound();
        $otherOffering = app(CreateLearningOffering::class)->handle($org, $actor, $release->id, $root->id, 'en', 'self_paced', null, null, null);
        app(SetLearningCompletionPolicy::class)->handle($org, $actor, $otherOffering->id, 'summative');
        app(OpenLearningOffering::class)->handle($org, $actor, $otherOffering->id);
        $otherLearner = User::factory()->create();
        $otherRegistration = app(RequestLearningRegistration::class)->handle($otherLearner, $otherOffering->public_key);
        $otherGrant = app(DecideLearningRegistration::class)->handle($org, $actor, $otherRegistration->id, 'approve', null);
        $otherAttempt = $start->handle($otherLearner, $otherGrant->id, $version->id, 'en');
        $submit->handle($otherLearner, $otherGrant->id, $otherAttempt->id, ['choice' => ['a'], 'essay' => 'Other offering']);
        $facilitator = User::factory()->create();
        $facilitatorMembership = Membership::query()->create(['organization_id' => $org->id, 'user_id' => $facilitator->id, 'status' => 'active']);
        $markingPath = "/work/{$org->slug}/learning/marking";
        $this->actingAs($facilitator)->get($markingPath)->assertForbidden();
        app(SetLearningFacilitator::class)->handle($org, $actor, $offering->id, $facilitatorMembership->id, true);
        $this->get($markingPath.'?attempt='.$attempt->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.id', $attempt->id)->where('canRelease', false)->where('queue.total', 2)->where('workspace.navigation.canFacilitateLearning', true));
        $this->get($markingPath.'?locale=fr&status=pending')->assertOk()->assertInertia(fn (Assert $page) => $page->where('queue.total', 1)->where('queue.rows.0.id', $attempt->id)->where('filters.locale', 'fr')->where('filters.status', 'pending'));
        $this->get($markingPath.'?offering='.$otherOffering->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('queue.total', 0)->has('filterOptions.offerings', 1)->where('filterOptions.offerings.0.id', $offering->id));
        $this->get($markingPath.'?search=File%20evidence&kind=formative')->assertOk()->assertInertia(fn (Assert $page) => $page->where('queue.total', 1)->where('queue.rows.0.id', $fileAttempt->id));
        $this->get($markingPath.'?status=released')->assertOk()->assertInertia(fn (Assert $page) => $page->where('queue.total', 0));
        $this->get($markingPath.'?attempt='.$otherAttempt->id)->assertNotFound();
        $this->postJson($markingPath.'/'.$otherAttempt->id.'/mark', ['marks' => ['essay' => ['reason' => 8000]], 'feedback' => 'Denied'])->assertNotFound();
        $this->get($staffPath)->assertForbidden();
        $this->postJson($markingPath.'/'.$attempt->id.'/release')->assertForbidden();
        $this->postJson($markingPath.'/'.$attempt->id.'/mark', ['marks' => ['essay' => ['reason' => 8000]], 'feedback' => 'Good evidence'])->assertRedirect();
        app(SetLearningFacilitator::class)->handle($org, $actor, $offering->id, $facilitatorMembership->id, false);
        $this->get($markingPath.'?attempt='.$attempt->id)->assertForbidden();
        $this->actingAs($learner);
        $marked = $attempt->fresh();
        /* Result was marked by the assigned facilitator and remains unreleased. */
        expect($marked->score)->toBe(9000)->and($marked->passed)->toBeTrue()->and($marked->released_at)->toBeNull();
        $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page->missing('assessment.attempt.score')->missing('assessment.attempt.review'));
        $transcriptPath = '/portal/learning/'.$grant->id.'/transcript';
        $this->getJson($transcriptPath)->assertOk()->assertJsonPath('rows.1.score', null)->assertJsonPath('rows.1.status', 'pending')->assertJsonMissingPath('rows.0.answers');
        app(LearningPlayer::class)->complete($learner, $grant->id, $node->id, 'fr');
        $completion = app(CompletionEvidence::class);
        expect($completion->evaluate($grant)['eligible'])->toBeFalse();
        expect(fn () => app(RecordLearningCompletion::class)->handle($org, $actor, $grant->id))->toThrow(ValidationException::class);
        $released = app(ReleaseLearningGrade::class)->handle($org, $actor, $attempt->id);
        $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page->where('assessment.attempt.score', 9000)->where('assessment.attempt.passed', true)->where('assessment.attempt.review.locale', 'fr')->where('assessment.attempt.review.questions.0.answers.0', 'A')->where('assessment.attempt.review.questions.1.answer', '<b>Explication</b>')->where('assessment.attempt.review.questions.1.criteria.0.label', 'Raisonnement')->where('assessment.attempt.review.questions.1.criteria.0.score', 8000)->has('assessment.attempt.review.submittedAt')->has('assessment.attempt.review.releasedAt')->missing('assessment.attempt.review.questions.0.correct'));
        expect($released->released_at)->not->toBeNull()->and($released->locale)->toBe('fr');
        expect($completion->evaluate($grant)['eligible'])->toBeTrue();
        $award = app(RecordLearningCompletion::class)->handle($org, $actor, $grant->id);
        expect($award->evidence['assessments'][0]['score'])->toBe(9000)->and($award->evidence['assessments'][0]['grade_revision'])->toBe(0);
        expect(app(RecordLearningCompletion::class)->handle($org, $actor, $grant->id)->id)->toBe($award->id);
        Bus::fake([BuildLearningCredential::class]);
        $credential = app(IssueLearningCredential::class)->handle($org, $actor, $award->id);
        (new BuildLearningCredential($credential->id))->failed(new RuntimeException('Synthetic worker failure'));
        expect($credential->fresh()->state)->toBe('failed');
        expect(app(IssueLearningCredential::class)->handle($org, $actor, $award->id)->id)->toBe($credential->id);
        app()->call([new BuildLearningCredential($credential->id), 'handle']);
        $credential->refresh();
        expect($credential->state)->toBe('ready')->and(Storage::disk('local')->exists($credential->storage_key))->toBeTrue();
        $bytes = Storage::disk('local')->get($credential->storage_key);
        expect($bytes)->toStartWith('%PDF-1.4')->and(hash('sha256', $bytes))->toBe($credential->checksum);
        expect(app(IssueLearningCredential::class)->handle($org, $actor, $award->id)->id)->toBe($credential->id);
        $pdfPath = '/portal/learning/records/'.$award->id.'/certificate/'.$credential->id;
        $this->get($pdfPath)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $preview = $this->get($pdfPath.'?preview=1')->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        expect($preview->getContent())->toBe(app(CertificatePdf::class)->preview($bytes));
        expect($preview->headers->get('Cache-Control'))->toContain('no-store');
        $this->get('/portal/learning?filter=completed')->assertOk()->assertInertia(fn (Assert $page) => $page->where('learning.summary.completed', 1)->where('learning.completed.certificateUrl', $pdfPath));
        $verificationPath = '/en/verify/certificate/'.$credential->reference;
        $this->getJson($verificationPath)->assertOk()->assertJsonPath('status', 'valid')->assertJsonPath('checksum', $credential->checksum)->assertJsonMissingPath('learner')->assertJsonMissingPath('score')->assertJsonMissingPath('course');
        $this->get('/fr/verify/certificate/'.$credential->reference)->assertOk()->assertSee('Certificat valide')->assertDontSee($award->learner_name)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        Storage::disk('local')->put($credential->storage_key, str_repeat('x', strlen($bytes)));
        $this->getJson($verificationPath)->assertOk()->assertJsonPath('status', 'unavailable');
        $this->get($pdfPath)->assertNotFound();
        $this->get($pdfPath.'?preview=1')->assertNotFound();
        expect(app(CredentialDirectory::class)->forRecord($award)[0]['artifactAvailable'])->toBeFalse()->and(app(CredentialDirectory::class)->forRecord($award)[0]['status'])->toBe('unavailable');
        expect(Artisan::call('learning:artifact-audit', ['--org' => (string) $org->id]))->toBe(1);
        expect(Artisan::output())->toContain('Credentials corrupt: 1');
        Storage::disk('local')->put($credential->storage_key, $bytes);
        expect(Artisan::call('learning:artifact-audit', ['--org' => (string) $org->id]))->toBe(0);
        expect(Artisan::output())->toContain('Credentials corrupt: 0');
        Storage::disk('local')->delete($credential->storage_key);
        $this->getJson($verificationPath)->assertOk()->assertJsonPath('status', 'unavailable');
        $this->get('/portal/learning?filter=completed')->assertOk()->assertInertia(fn (Assert $page) => $page->missing('learning.completed.certificateUrl'));
        $this->get($pdfPath)->assertNotFound();
        Storage::disk('local')->put($credential->storage_key, $bytes);

        $this->actingAs($otherLearner)->get($pdfPath)->assertNotFound();
        $this->get($pdfPath.'?preview=1')->assertNotFound();
        $this->actingAs($learner);

        $recordPath = '/portal/learning/records/'.$award->id;
        $this->get($recordPath)->assertOk()->assertInertia(fn (Assert $page) => $page->component('portal/learning-record')->where('record.grantId', $grant->id)->where('record.evidence.assessments.0.score', 9000)->where('record.reviewNeeded', false));
        $this->getJson($transcriptPath)->assertOk()->assertJsonPath('rows.1.score', 9000)->assertJsonPath('rows.1.status', 'passed');
        $this->actingAs($otherLearner)->getJson($transcriptPath)->assertNotFound();
        $this->get($recordPath)->assertNotFound();
        $this->actingAs($learner);

        $correction = app(CorrectLearningGrade::class);
        $corrected = $correction->handle($org, $actor, $attempt->id, 0, ['essay' => ['reason' => 6000]], 'Revised feedback', 'Rubric moderation');
        expect($corrected->score)->toBe(8000)->and($corrected->revision)->toBe(1);
        expect(fn () => $corrected->update(['score' => 5000]))->toThrow(LogicException::class);
        expect(fn () => $corrected->delete())->toThrow(LogicException::class);
        expect($attempt->fresh()->score)->toBe(9000)->and($attempt->fresh()->feedback)->toBe('Good evidence');
        $this->getJson($transcriptPath)->assertOk()->assertJsonPath('rows.1.score', 8000)->assertJsonPath('rows.1.revision', 1)->assertJsonMissingPath('rows.0.reason');
        $this->get($path)->assertOk()->assertInertia(fn (Assert $page) => $page->where('assessment.attempt.score', 8000)->where('assessment.attempt.feedback', 'Revised feedback')->where('assessment.attempt.gradeRevision', 1)->where('assessment.attempt.review.questions.1.criteria.0.score', 6000)->has('assessment.attempt.review.correctedAt')->missing('assessment.attempt.correctionReason'));
        expect(fn () => $correction->handle($org, $actor, $attempt->id, 0, ['essay' => ['reason' => 10000]], 'Stale', 'Stale correction'))->toThrow(ValidationException::class);
        $this->actingAs($owner)->get("/work/{$org->slug}/learning/marking?attempt=".$attempt->id)->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected.score', 8000)->where('selected.gradeRevision', 1)->where('selected.corrections.0.reason', 'Rubric moderation'));
        $reportPath = "/work/{$org->slug}/learning/reports";
        $report = $this->actingAs($owner)->getJson($reportPath)->assertOk()->assertJsonMissingPath('assessments.0.feedback')->json();
        $results = $report['assessments'] ?? [];
        expect($results)->toBeArray();
        $result = null;
        foreach ($results as $candidate) {
            if ($candidate['title'] === $version->definition['titles']['fr']) {
                $result = $candidate;
                break;
            }
        }
        expect($result)->not->toBeNull();
        expect($result['average'])->toEqual(80)->and($result['attempts'])->toBe(1)->and($result['passRate'])->toEqual(100);
        $this->actingAs($learner)->getJson($reportPath)->assertNotFound();
        $this->actingAs($owner);
        $correctPath = "/work/{$org->slug}/learning/marking/".$attempt->id.'/correct';
        $this->postJson($correctPath, ['marks' => ['essay' => ['reason' => 7000]], 'revision' => 0, 'feedback' => 'private feedback', 'reason' => 'private reason'])->assertUnprocessable();
        $this->post($correctPath, ['marks' => ['essay' => ['reason' => 7000]], 'revision' => 0, 'feedback' => 'private feedback', 'reason' => 'private reason'])->assertRedirect()->assertSessionMissing('_old_input.reason')->assertSessionMissing('_old_input.feedback');
        $this->actingAs($learner)->postJson($correctPath, ['marks' => ['essay' => ['reason' => 10000]], 'revision' => 1, 'reason' => 'Self'])->assertNotFound();

        expect(fn () => app(MarkLearningAttempt::class)->handle($org, $actor, $attempt->id, ['essay' => ['reason' => 10000]], 'Changed'))->toThrow(ValidationException::class);
        expect(fn () => $submit->handle(User::factory()->create(), $grant->id, $attempt->id, ['choice' => ['b'], 'essay' => 'Other']))->toThrow(ValidationException::class);
        $second = $start->handle($learner, $grant->id, $version->id, 'en');
        expect($completion->evaluate($grant)['eligible'])->toBeTrue();
        $correction->handle($org, $actor, $attempt->id, 1, ['essay' => ['reason' => 2000]], 'Moderation', 'Revised score');
        expect($completion->evaluate($grant)['eligible'])->toBeFalse();
        expect($completion->reviewNeeded($award))->toBeTrue()->and($award->fresh()->evidence['assessments'][0]['score'])->toBe(9000);
        $this->getJson($verificationPath)->assertOk()->assertJsonPath('status', 'review_required');
        expect(fn () => app(ReissueLearningCredential::class)->handle($org, $actor, $award->id, $credential->id, 'Review'))->toThrow(ValidationException::class);
        $correction->handle($org, $actor, $attempt->id, 2, ['essay' => ['reason' => 8000]], 'Reviewed', 'Reviewed evidence');
        $templatePath = "/work/{$org->slug}/learning/certificates/templates";
        $this->actingAs($owner)->get($templatePath)->assertOk()->assertInertia(fn (Assert $page) => $page->component('learning/certificate-templates')->where('studio.current.version', 0));
        $this->get($templatePath.'/preview/teal?locale=fr')->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Cache-Control', 'no-store, private');
        $this->post($templatePath, ['label' => 'Synthetic future design', 'palette' => 'teal', 'expectedVersion' => 0])->assertRedirect();
        $this->getJson($templatePath)->assertOk()->assertJsonPath('current.version', 1)->assertJsonPath('current.palette', 'teal');
        $this->postJson($templatePath, ['label' => 'Stale change', 'palette' => 'navy', 'expectedVersion' => 0])->assertUnprocessable();
        $this->actingAs($learner)->get($templatePath)->assertNotFound();
        expect(hash('sha256', Storage::disk('local')->get($credential->storage_key)))->toBe($credential->checksum);
        $replacement = app(ReissueLearningCredential::class)->handle($org, $actor, $award->id, $credential->id, 'Evidence corrected');
        expect($replacement->template)->toBe('elcomware-landscape-v3')->and($replacement->snapshot['design']['version'])->toBe(1)->and($replacement->snapshot['design']['palette'])->toBe('teal');

        app()->call([new BuildLearningCredential($replacement->id), 'handle']);
        $replacement->refresh();
        expect($replacement->state)->toBe('ready')->and($replacement->revision)->toBe(2)->and($replacement->reference)->not->toBe($credential->reference);
        $this->getJson($verificationPath)->assertOk()->assertJsonPath('status', 'superseded');
        $this->actingAs($owner)->post($templatePath, ['label' => 'Second future design', 'palette' => 'navy', 'expectedVersion' => 1])->assertRedirect();
        $this->getJson($templatePath)->assertOk()->assertJsonPath('current.version', 2)->assertJsonCount(2, 'rows');
        expect($replacement->fresh()->snapshot['design']['palette'])->toBe('teal')
            ->and(hash('sha256', Storage::disk('local')->get($replacement->storage_key)))->toBe($replacement->checksum)
            ->and(app(IssueLearningCredential::class)->handle($org, $actor, $award->id)->id)->toBe($replacement->id);
        $replacementPath = '/en/verify/certificate/'.$replacement->reference;
        $this->getJson($replacementPath)->assertOk()->assertJsonPath('status', 'valid');
        app(WithdrawLearningCredential::class)->handle($org, $actor, $award->id, $replacement->id, 'Further moderation');
        $this->getJson($replacementPath)->assertOk()->assertJsonPath('status', 'withdrawn')->assertJsonMissingPath('reason');

        $documentIndex = app(LearningDocumentIndex::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $documents = $documentIndex->entries($learner, null, '', null, 20);
        $documentQueries = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($documentQueries)->toBe(3);
        expect(array_map(fn ($item) => $item->kind->value, $documents))->toContain('certificate', 'completion', 'transcript');
        expect($documentIndex->entries($otherLearner, ClientDocumentKind::Certificate, '', null, 20))->toBe([]);
        $firstPage = $documentIndex->entries($learner, null, '', null, 2);
        $last = $firstPage[1];
        $nextPage = $documentIndex->entries($learner, null, '', new ClientDocumentCursor($last->date, $last->kind, $last->id), 20);
        expect(array_map(fn ($item) => $item->order(), array_merge($firstPage, $nextPage)))->toBe(array_map(fn ($item) => $item->order(), $documents));
        expect($documentIndex->entries($learner, null, 'not-real%', null, 20))->toBe([]);
        $this->actingAs($learner)->get('/portal/documents?kind=certificate')->assertOk()->assertInertia(fn (Assert $page) => $page->component('portal/documents')->has('documents.rows', 2)->where('documents.rows.0.kind', 'certificate'));
        $this->actingAs($otherLearner)->get('/portal/documents?kind=certificate')->assertOk()->assertInertia(fn (Assert $page) => $page->has('documents.rows', 0));
        $this->actingAs($learner);
        $this->get($recordPath)->assertOk()->assertInertia(fn (Assert $page) => $page->where('record.reviewNeeded', true)->where('record.evidence.assessments.0.score', 9000));
        $this->travel(31)->minutes();
        expect(fn () => $submit->handle($learner, $grant->id, $second->id, ['choice' => ['a'], 'essay' => 'Late']))->toThrow(ValidationException::class);
        expect(fn () => $start->handle($learner, $grant->id, $version->id, 'en'))->toThrow(ValidationException::class);
        app(ChangeLearningGrant::class)->handle($org, $actor, $grant->id, 'suspend', 'Synthetic access suspension');
        $this->get($recordPath)->assertOk();
        expect(count($documentIndex->entries($learner, ClientDocumentKind::Certificate, '', null, 20)))->toBe(2);
        $this->getJson($transcriptPath)->assertOk()->assertJsonPath('total', 3)->assertJsonPath('rows.1.score', 9000)->assertJsonPath('rows.2.score', null);
        $this->get($transcriptPath)->assertOk()->assertInertia(fn (Assert $page) => $page->component('portal/learning-transcript')->where('transcript.total', 3));
        $resultsPath = '/portal/learning/results?grant='.$grant->id;
        $this->get($resultsPath)->assertOk()->assertInertia(fn (Assert $page) => $page->component('portal/learning-results')->where('results.selected.grantId', $grant->id)->where('results.transcript.total', 3));
        $this->getJson($resultsPath)->assertOk()->assertJsonPath('selected.grantId', $grant->id)->assertJsonPath('transcript.rows.1.score', 9000)->assertJsonPath('transcript.rows.2.score', null)
            ->assertJsonMissingPath('transcript.rows.1.answers')->assertJsonMissingPath('document.credentials.0.storage_key');
        $this->getJson($resultsPath.'&tab=certificates')->assertOk()->assertJsonPath('transcript', null)->assertJsonPath('document.id', $award->id);
        $this->getJson('/portal/learning/results?search=no-such-synthetic-course')->assertOk()->assertJsonPath('selected', null)->assertJsonPath('courseTotal', 0);

        $this->actingAs($otherLearner)->getJson($resultsPath)->assertNotFound();
        $this->actingAs($learner);

        $staffTranscript = "/work/{$org->slug}/learning/completions/".$grant->id.'/transcript';
        $this->actingAs($owner)->get($staffTranscript)->assertOk()->assertInertia(fn (Assert $page) => $page->component('learning/transcript')->where('transcript.total', 3));
        $registerPath = "/work/{$org->slug}/learning/records";
        $this->get($registerPath)->assertOk()->assertInertia(fn (Assert $page) => $page->component('learning/records')->where('register.stats.total', 2)->where('register.stats.completed', 1)->where('register.total', 2));
        $this->getJson($registerPath.'?state=suspended')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('rows.0.id', $grant->id)->assertJsonMissingPath('rows.0.email')->assertJsonMissingPath('rows.0.answers');
        $this->getJson($registerPath.'?view=learners&learner='.$learner->id.'&grant='.$grant->id)->assertOk()
            ->assertJsonPath('stats.total', 2)->assertJsonPath('total', 2)
            ->assertJsonPath('selected.id', $learner->id)->assertJsonPath('selected.enrolments.0.id', $grant->id)
            ->assertJsonPath('selected.grant.state', 'suspended')->assertJsonPath('selected.grant.canResume', true)
            ->assertJsonPath('selected.history.0.to', 'suspended')->assertJsonMissingPath('selected.grant.answers');
        $this->getJson($registerPath.'?view=learners&learner='.$learner->id.'&grant='.$otherGrant->id)->assertNotFound();
        $this->getJson($registerPath.'?view=learners&learner='.$learner->id.'&grant='.$grant->id.'&tab=results')->assertOk()
            ->assertJsonPath('selected.results.grantId', $grant->id)->assertJsonPath('selected.results.rows.1.score', 9000);
        $this->getJson($registerPath.'?view=learners&learner='.$learner->id.'&grant='.$grant->id.'&tab=documents')->assertOk()
            ->assertJsonPath('selected.documents.reference', $award->reference)->assertJsonMissingPath('selected.documents.credentials.0.storage_key');

        $this->actingAs($foreignOwner)->getJson("/work/{$foreign->slug}/learning/records")->assertOk()->assertJsonPath('total', 0);
        $certificateDesk = "/work/{$org->slug}/learning/certificates";
        $this->actingAs($owner)->get($certificateDesk.'?grant='.$grant->id)->assertOk()->assertInertia(fn (Assert $page) => $page->component('learning/certificates')->where('desk.stats.recorded', 1)->where('desk.total', 1)->where('desk.rows.0.grantId', $grant->id)->where('desk.rows.0.state', 'withdrawn')->where('desk.selected.credential.status', 'withdrawn')->where('desk.selected.credential.id', $replacement->id)->missing('desk.selected.credential.storage_key')->missing('desk.selected.answers'));
        $this->getJson($certificateDesk.'?state=failed')->assertOk()->assertJsonPath('total', 0);
        $this->actingAs($foreignOwner)->getJson("/work/{$foreign->slug}/learning/certificates?grant={$grant->id}")->assertNotFound();
        $this->actingAs($learner)->get($certificateDesk)->assertNotFound();
        $register = app(LearningRegister::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $register->load($org, '', 'all', 1, 20);
        $smallQueries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $resultsDirectory = app(ClientLearningResults::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $resultsDirectory->read($learner, $grant->id, '', 1, 1, 'results');
        $smallResultsQueries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $learnerDesk = app(LearnerDesk::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $learnerDesk->load($org, $actor, $learner->name, 'all', 1, 20, $learner->id, $grant->id, 'enrolments', 1);
        $smallLearnerQueries = count(DB::getQueryLog());
        DB::disableQueryLog();
        $certificateRegister = app(CertificateDesk::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $certificateRegister->load($org, '', 'all', 1, $grant->id);
        $smallCertificateQueries = count(DB::getQueryLog());
        DB::disableQueryLog();
        for ($i = 0; $i < 30; $i++) {
            $newLearner = User::factory()->create();
            $newRegistration = app(RequestLearningRegistration::class)->handle($newLearner, $otherOffering->public_key);
            $newGrant = app(DecideLearningRegistration::class)->handle($org, $actor, $newRegistration->id, 'approve', null);
            app(LearningPlayer::class)->complete($newLearner, $newGrant->id, $node->id, 'en');
            $newAttempt = $start->handle($newLearner, $newGrant->id, $version->id, 'en');
            $submit->handle($newLearner, $newGrant->id, $newAttempt->id, ['choice' => ['a'], 'essay' => 'Synthetic review evidence']);
            app(MarkLearningAttempt::class)->handle($org, $actor, $newAttempt->id, ['essay' => ['reason' => 8000]], 'Reviewed');
            app(ReleaseLearningGrade::class)->handle($org, $actor, $newAttempt->id);
            app(RecordLearningCompletion::class)->handle($org, $actor, $newGrant->id);
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $big = $register->load($org, '', 'all', 1, 20);
        $bigQueries = count(DB::getQueryLog());
        DB::disableQueryLog();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $bigCertificateRegister = $certificateRegister->load($org, '', 'all', 1, $grant->id);
        $bigCertificateQueries = count(DB::getQueryLog());
        DB::disableQueryLog();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $afterGrowth = $documentIndex->entries($learner, null, '', null, 20);
        $documentQueriesAfterGrowth = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($documentQueriesAfterGrowth)->toBe($documentQueries)->and(count($afterGrowth))->toBe(count($documents));
        DB::enableQueryLog();
        DB::flushQueryLog();
        $learnerDesk->load($org, $actor, $learner->name, 'all', 1, 20, $learner->id, $grant->id, 'enrolments', 1);
        $bigLearnerQueries = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($bigLearnerQueries)->toBe($smallLearnerQueries);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $resultsDirectory->read($learner, $grant->id, '', 1, 1, 'results');
        $bigResultsQueries = count(DB::getQueryLog());
        DB::disableQueryLog();
        expect($bigResultsQueries)->toBe($smallResultsQueries);
        expect($bigCertificateQueries)->toBe($smallCertificateQueries)->and($bigCertificateRegister['total'])->toBe(31)->and(count($bigCertificateRegister['rows']))->toBe(20);
        expect(count($certificateRegister->load($org, '', 'unissued', 2, null)['rows']))->toBe(10);
        expect($smallQueries)->toBe(3)->and($bigQueries)->toBe(3)->and($big['total'])->toBe(32)->and(count($big['rows']))->toBe(20);
        expect($register->load($org, $learner->name, 'suspended', 1, 20)['rows'][0]['id'])->toBe($grant->id);
        $this->actingAs($facilitator)->get($registerPath)->assertForbidden();
        $this->actingAs($facilitator)->get($staffTranscript)->assertForbidden();
        $this->actingAs($learner)->get($transcriptPath.'?print=1')->assertOk()->assertSee('Transcript')->assertDontSee('Good evidence')->assertDontSee('Rubric moderation')->assertHeader('Cache-Control', 'no-store, private');
        $this->get($transcriptPath.'?print=1&preview=1')->assertOk()->assertDontSee('window.print()', false);
        $this->get($pdfPath)->assertOk();
        $this->get('/portal/learning/'.$grant->id)->assertNotFound();
        $this->get('/portal/learning?filter=completed')->assertOk()->assertInertia(fn (Assert $page) => $page->where('learning.rows.0.completionRecordId', $award->id)->where('learning.rows.0.grantId', null));
    }
}
