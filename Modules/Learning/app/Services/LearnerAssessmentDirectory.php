<?php

namespace Modules\Learning\Services;

use App\Contracts\Learning\ClientAssessments;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Modules\Learning\Actions\SaveLearningAttemptDraft;
use Modules\Learning\Actions\StartLearningAttempt;
use Modules\Learning\Actions\SubmitLearningAttempt;
use Modules\Learning\Models\LearningAssessmentVersion;
use Modules\Learning\Models\LearningAttempt;
use Modules\Learning\Models\LearningGradeCorrection;
use Modules\Learning\Models\LearningOffering;
use Symfony\Component\HttpFoundation\Response;

final readonly class LearnerAssessmentDirectory implements ClientAssessments
{
    public function __construct(private LearnerAccess $access, private LearningPlayer $player, private StartLearningAttempt $startAttempt, private SubmitLearningAttempt $submitAttempt, private SaveLearningAttemptDraft $draftAttempt, private AttemptEvidence $evidence, private ReleasedAttemptReview $reviews) {}

    public function view(User $user, int $grant, int $version, ?string $locale): ?array
    {
        $active = $this->access->active($user, $grant);
        if ($active === null) {
            return null;
        }
        $row = LearningAssessmentVersion::query()->where('organization_id', $active->organization_id)->where('release_id', $active->release_id)->whereKey($version)->first();
        $offering = LearningOffering::query()->where('organization_id', $active->organization_id)->whereKey($active->offering_id)->first();
        if ($row === null || $offering === null) {
            return null;
        }
        $definition = $row->definition;
        $attempt = LearningAttempt::query()->where('organization_id', $active->organization_id)->where('grant_id', $grant)->where('version_id', $version)->where('user_id', $user->id)->orderByDesc('attempt_no')->first();
        $locale = $attempt !== null && in_array($attempt->state, ['started', 'pending_marking'], true) ? $attempt->locale : strtolower($locale ?? ($attempt === null ? $offering->locale : $attempt->locale));
        if (! isset($definition['titles'][$locale]) || ! $this->player->permitsLesson($user, $grant, $row->lesson_node_id, $locale)) {
            return null;
        }
        $state = $attempt?->state;
        if ($state === 'started' && $attempt->deadline_at !== null && $attempt->deadline_at <= now()) {
            $state = 'expired';
        }
        $canStart = $attempt === null || (($state === 'expired' || ($state === 'graded' && $attempt->released_at !== null)) && $attempt->attempt_no < $definition['max_attempts']);
        $result = ['grantId' => $grant, 'versionId' => $version, 'lessonId' => $row->lesson_node_id, 'title' => $definition['titles'][$locale], 'instructions' => $definition['instructions'][$locale], 'locale' => $locale, 'kind' => $definition['kind'], 'maxAttempts' => $definition['max_attempts'], 'timeLimit' => $definition['time_limit_minutes'], 'passThreshold' => $definition['pass_threshold'], 'canStart' => $canStart, 'attempt' => null];
        if ($attempt !== null) {
            $result['attempt'] = ['id' => $attempt->id, 'number' => $attempt->attempt_no, 'state' => $state, 'locale' => $attempt->locale, 'deadline' => $attempt->deadline_at?->toIso8601String(), 'released' => $attempt->released_at !== null];
            if ($state === 'graded' && $attempt->released_at !== null) {
                $correction = LearningGradeCorrection::query()->where('organization_id', $active->organization_id)->where('attempt_id', $attempt->id)->orderByDesc('revision')->first();
                $result['attempt'] += ['score' => $correction === null ? $attempt->score : $correction->score, 'passed' => $correction === null ? $attempt->passed : $correction->passed, 'feedback' => $correction === null ? $attempt->feedback : $correction->feedback, 'gradeRevision' => $correction === null ? 0 : $correction->revision, 'review' => $this->reviews->project($attempt, $definition, $correction)];
            }
        }
        if ($state === 'started') {
            $result['attempt']['draftAnswers'] = $attempt->draft_answers ?? [];
            $result['attempt']['evidenceFiles'] = $this->evidence->files($attempt);
            $result['attempt']['draftRevision'] = $attempt->draft_revision;
            $sections = [];
            foreach ($definition['sections'] as $section) {
                $questions = [];
                foreach ($section['questions'] as $q) {
                    $questions[] = ['id' => $q['id'], 'type' => $q['type'], 'weight' => $q['weight'], 'prompt' => $q['prompts'][$locale],
                        'choices' => array_map(fn ($c) => ['id' => $c['id'], 'label' => $c['labels'][$locale]], $q['choices']),
                        'rubric' => array_map(fn ($r) => ['id' => $r['id'], 'label' => $r['labels'][$locale], 'weight' => $r['weight']], $q['rubric'])];
                }
                $sections[] = ['id' => $section['id'], 'title' => $section['titles'][$locale], 'weight' => $section['weight'], 'questions' => $questions];
            }
            $result['sections'] = $sections;
        }

        return $result;
    }

    public function start(User $user, int $grant, int $version, string $locale): bool
    {
        if ($this->view($user, $grant, $version, $locale) === null) {
            return false;
        }
        $this->startAttempt->handle($user, $grant, $version, $locale);

        return true;
    }

    public function draft(User $user, int $grant, int $version, int $attempt, int $revision, array $answers): bool
    {
        return $this->draftAttempt->handle($user, $grant, $version, $attempt, $revision, $answers);
    }

    public function uploadEvidence(User $user, int $grant, int $version, int $attempt, string $question, UploadedFile $file): ?array
    {
        return $this->evidence->upload($user, $grant, $version, $attempt, $question, $file);
    }

    public function downloadEvidence(User $user, int $grant, int $version, int $attempt, string $key): ?Response
    {
        return $this->evidence->learnerDownload($user, $grant, $version, $attempt, $key);
    }

    /** @param array<string,mixed> $answers */
    public function submit(User $user, int $grant, int $version, int $attempt, array $answers): bool
    {
        if (! LearningAttempt::query()->where('user_id', $user->id)->where('grant_id', $grant)->where('version_id', $version)->whereKey($attempt)->exists()) {
            return false;
        }
        $this->submitAttempt->handle($user, $grant, $attempt, $answers);

        return true;
    }
}
