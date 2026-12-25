<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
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
use Modules\Learning\Actions\SetLearningCompletionPolicy;
use Modules\Learning\Actions\StartLearningAttempt;
use Modules\Learning\Services\CompletionEvidence;
use Modules\Learning\Services\CurriculumWorkspace;
use Modules\Learning\Services\LearningPlayer;
use Modules\Learning\Services\LessonAccessPolicy;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('freezes source-only lesson access and prevents locked content and completion in any locale', function (): void {
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic gated learning', 'learning-gate');
    $actor = Membership::where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
    $create = app(CreateCurriculumNode::class);
    $save = app(SaveCurriculumTranslation::class);
    $review = app(ReviewCurriculumTranslation::class);
    $publish = app(PublishCurriculumRelease::class);
    $root = $create->handle($org, $actor, null, 'course', 'en');
    $module = $create->handle($org, $actor, $root->id, 'module', 'en');
    $unit = $create->handle($org, $actor, $module->id, 'unit', 'en');
    $first = $create->handle($org, $actor, $unit->id, 'lesson', 'en');
    $second = $create->handle($org, $actor, $unit->id, 'lesson', 'en');
    $optional = $create->handle($org, $actor, $unit->id, 'lesson', 'en');
    $base = ['format' => 'plain', 'outcomes' => [], 'activities' => [], 'resources' => []];
    foreach ([$root, $module, $unit, $first, $second, $optional] as $node) {
        $enContent = $base;
        if ($node->id === $second->id) {
            $enContent['settings'] = ['required' => true, 'prerequisites' => [$first->id]];
            $enContent['resources'] = [['kind' => 'website', 'title' => 'Locked resource', 'url' => 'https://example.test/lesson']];
        } elseif ($node->id === $optional->id) {
            $enContent['settings'] = ['required' => false];
        }
        $row = $save->handle($org, $actor, $node->id, 'en', 0, $node->kind.' '.$node->id, 'Private notes '.$node->id, $enContent);
        $review->handle($org, $actor, $node->id, 'en', $row->revision);
        $frContent = $base;
        if ($node->id === $second->id) {
            $frContent['settings'] = ['required' => false, 'prerequisites' => []];
        }
        $fr = $save->handle($org, $actor, $node->id, 'fr', 0, 'FR '.$node->id, 'Notes privées '.$node->id, $frContent);
        if ($node->id === $second->id) {
            expect(isset($fr->content['settings']['required']))->toBeFalse();
        }
        $review->handle($org, $actor, $node->id, 'fr', $fr->revision);
    }
    $workspace = app(CurriculumWorkspace::class)->selection($org, $root->id, $second->id, 'en');
    expect(array_column($workspace['selected']['prerequisiteChoices'], 'id'))->toBe([$first->id]);
    $release = $publish->handle($org, $actor, $root->id, ['en', 'fr'], 0);
    $access = collect($release->snapshot)->firstWhere('id', $second->id)['access'];
    expect($access)->toBe(['required' => true, 'prerequisites' => [$first->id]]);
    $definition = ['titles' => ['en' => 'Gated practice', 'fr' => 'Exercice'], 'instructions' => ['en' => 'Answer', 'fr' => 'Répondez'], 'kind' => 'formative', 'max_attempts' => 1, 'time_limit_minutes' => null, 'pass_threshold' => null, 'feedback' => 'immediate',
        'sections' => [['id' => 's1', 'weight' => 10000, 'titles' => ['en' => 'Questions', 'fr' => 'Questions'], 'questions' => [['id' => 'q1', 'type' => 'single', 'weight' => 10000, 'prompts' => ['en' => 'Choose', 'fr' => 'Choisissez'], 'choices' => [['id' => 'a', 'labels' => ['en' => 'A', 'fr' => 'A']], ['id' => 'b', 'labels' => ['en' => 'B', 'fr' => 'B']]], 'correct' => ['a'], 'rubric' => []]]]]];
    $draft = app(SaveLearningAssessment::class)->handle($org, $actor, $release->id, $second->id, null, 0, $definition);
    $version = app(PublishLearningAssessment::class)->handle($org, $actor, $draft->id, $draft->revision);
    $offering = app(CreateLearningOffering::class)->handle($org, $actor, $release->id, $root->id, 'en', 'self_paced', null, null, null);
    app(SetLearningCompletionPolicy::class)->handle($org, $actor, $offering->id, 'lessons');
    app(OpenLearningOffering::class)->handle($org, $actor, $offering->id);
    $learner = User::factory()->create();
    $registration = app(RequestLearningRegistration::class)->handle($learner, $offering->public_key);
    $grant = app(DecideLearningRegistration::class)->handle($org, $actor, $registration->id, 'approve', null);
    $player = app(LearningPlayer::class);
    $course = $player->course($learner, $grant->id, null, 'en');
    $tree = $course['tree'] ?? [];
    if (! is_array($tree)) {
        throw new RuntimeException('Missing course tree');
    }
    $indexed = array_column($tree, null, 'id');
    expect($course['selected']['id'])->toBe($first->id)
        ->and($indexed[$second->id]['locked'])->toBeTrue()
        ->and($indexed[$optional->id]['required'])->toBeFalse();
    expect($player->course($learner, $grant->id, $second->id, 'en'))->toBeNull()
        ->and($player->course($learner, $grant->id, $second->id, 'fr'))->toBeNull()
        ->and($player->permitsLesson($learner, $grant->id, $second->id, 'fr'))->toBeFalse()
        ->and($player->saveNote($learner, $grant->id, $second->id, 'Locked note', 0))->toBeNull()
        ->and($player->complete($learner, $grant->id, $second->id, 'fr'))->toBeFalse();
    expect(fn () => app(StartLearningAttempt::class)->handle($learner, $grant->id, $version->id, 'fr'))->toThrow(ValidationException::class);
    expect($player->complete($learner, $grant->id, $first->id, 'en'))->toBeTrue()
        ->and($player->permitsLesson($learner, $grant->id, $second->id, 'fr'))->toBeTrue()
        ->and($player->course($learner, $grant->id, $second->id, 'fr')['selected']['notes'])->toBe('Notes privées '.$second->id)
        ->and($player->complete($learner, $grant->id, $second->id, 'fr'))->toBeTrue();
    expect(app(StartLearningAttempt::class)->handle($learner, $grant->id, $version->id, 'fr')->locale)->toBe('fr');
    $evidence = app(CompletionEvidence::class)->evaluate($grant);
    expect($evidence['eligible'])->toBeTrue()->and($evidence['lessons'])->toBe(['completed' => 2, 'required' => 2]);
    $bad = $base;
    $bad['settings'] = ['required' => true, 'prerequisites' => [$optional->id]];
    $updated = $save->handle($org, $actor, $first->id, 'en', 1, 'Invalid forward prerequisite', 'Notes', $bad);
    $review->handle($org, $actor, $first->id, 'en', $updated->revision);
    expect(fn () => $publish->handle($org, $actor, $root->id, ['en'], 1))->toThrow(ValidationException::class);
    expect($release->fresh()->snapshot)->toBe($release->snapshot);
});

it('rejects self, foreign course, optional and forward prerequisites including all optional curricula', function (): void {
    $root = ['id' => 1, 'kind' => 'course', 'parent_id' => null];
    $module = ['id' => 2, 'kind' => 'module', 'parent_id' => 1];
    $unit = ['id' => 3, 'kind' => 'unit', 'parent_id' => 2];
    $first = ['id' => 4, 'kind' => 'lesson', 'parent_id' => 3, 'access' => ['required' => true, 'prerequisites' => []]];
    $second = ['id' => 5, 'kind' => 'lesson', 'parent_id' => 3, 'access' => ['required' => true, 'prerequisites' => [4]]];
    LessonAccessPolicy::validateRelease([$root, $module, $unit, $first, $second]);
    foreach ([5, 99] as $id) {
        $invalid = $second;
        $invalid['access']['prerequisites'] = [$id];
        expect(fn () => LessonAccessPolicy::validateRelease([$root, $module, $unit, $first, $invalid]))->toThrow(ValidationException::class);
    }
    $later = $first;
    $later['access']['prerequisites'] = [5];
    expect(fn () => LessonAccessPolicy::validateRelease([$root, $module, $unit, $later, $second]))->toThrow(ValidationException::class);
    $optional = $first;
    $optional['access']['required'] = false;
    expect(fn () => LessonAccessPolicy::validateRelease([$root, $module, $unit, $optional, $second]))->toThrow(ValidationException::class);
    expect(fn () => LessonAccessPolicy::validateRelease([$root, $module, $unit, $optional]))->toThrow(ValidationException::class);
});
