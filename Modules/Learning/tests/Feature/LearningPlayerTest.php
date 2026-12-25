<?php

use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Learning\Actions\ChangeLearningGrant;
use Modules\Learning\Actions\CreateCurriculumNode;
use Modules\Learning\Actions\CreateLearningOffering;
use Modules\Learning\Actions\DecideLearningRegistration;
use Modules\Learning\Actions\OpenLearningOffering;
use Modules\Learning\Actions\PublishCurriculumRelease;
use Modules\Learning\Actions\RequestLearningRegistration;
use Modules\Learning\Actions\ReviewCurriculumTranslation;
use Modules\Learning\Actions\SaveCurriculumTranslation;
use Modules\Learning\Services\LearnerDirectory;
use Tests\TestCase;

final class LearningPlayerTest extends TestCase
{
    use RefreshDatabase;

    public function test_course_grant_only_reads_its_frozen_subtree_and_progress_is_shared_between_languages(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic player', 'learning-player');
        $actor = Membership::where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $create = app(CreateCurriculumNode::class);
        $save = app(SaveCurriculumTranslation::class);
        $review = app(ReviewCurriculumTranslation::class);
        $programme = $create->handle($org, $actor, null, 'programme', 'en');
        $write = function ($node, string $label) use ($save, $review, $org, $actor) {
            foreach (['en', 'fr'] as $locale) {
                $content = ['format' => 'plain', 'outcomes' => [['level' => 'apply', 'text' => 'Learner outcome']], 'activities' => [['stage' => 'teach', 'minutes' => 10, 'text' => 'PRIVATE TEACHER PLAN']], 'resources' => []];
                $row = $save->handle($org, $actor, $node->id, $locale, 0, $label.' '.$locale, 'Learner notes '.$locale, $content);
                $review->handle($org, $actor, $node->id, $locale, $row->revision);
            }
        };
        $write($programme, 'Programme');
        $courses = [];
        $lessons = [];
        foreach (['Allowed', 'Other private course'] as $label) {
            $parent = $programme->id;
            foreach (['course', 'module', 'unit', 'lesson'] as $kind) {
                $node = $create->handle($org, $actor, $parent, $kind, 'en');
                $write($node, $label.' '.$kind);
                $parent = $node->id;
                if ($kind === 'course') {
                    $courses[] = $node->id;
                }
                if ($kind === 'lesson') {
                    $lessons[] = $node->id;
                }
            }
        }
        $release = app(PublishCurriculumRelease::class)->handle($org, $actor, $programme->id, ['en', 'fr'], 0);
        $offering = app(CreateLearningOffering::class)->handle($org, $actor, $release->id, $courses[0], 'en', 'self_paced', null, null, null);
        $migration = require __DIR__.'/../../database/migrations/2026_12_25_170000_create_learning_progress.php';
        $migration->down();
        $migration->up();
        expect($offering->fresh()->lesson_count)->toBe(1);
        app(OpenLearningOffering::class)->handle($org, $actor, $offering->id);
        $learner = User::factory()->create();
        $registration = app(RequestLearningRegistration::class)->handle($learner, $offering->public_key);
        $grant = app(DecideLearningRegistration::class)->handle($org, $actor, $registration->id, 'approve', null);
        $path = '/portal/learning/'.$grant->id;
        $this->actingAs($learner)->get('/portal')->assertOk()->assertInertia(fn (Assert $page) => $page->component('portal/home')->where('learning.0.grantId', $grant->id)->where('portalLearningUrl', '/portal/learning'));
        $this->get('/portal/learning')->assertOk()->assertInertia(fn (Assert $page) => $page->component('portal/learning-home')->where('learning.rows.0.grantId', $grant->id)->where('learning.rows.0.lessonCount', 1)->where('learning.rows.0.completedLessons', 0));
        $this->get('/portal/learning?filter=current&search=Nonexistent')->assertOk()->assertInertia(fn (Assert $page) => $page->where('learning.total', 0)->where('learning.summary.inProgress', 1)->where('learning.featured.grantId', $grant->id));
        $this->get('/portal/learning?filter=completed')->assertOk()->assertInertia(fn (Assert $page) => $page->where('learning.total', 0)->where('learning.summary.completed', 0));
        $this->get('/portal/learning?locale=fr')->assertOk()->assertInertia(fn (Assert $page) => $page->where('learning.total', 0)->where('learning.featured', null));

        $this->get($path.'?node='.$courses[0].'&locale=fr')->assertOk()->assertInertia(fn (Assert $page) => $page->where('course.selected.kind', 'course')->where('course.path.nextLessonId', $lessons[0])->where('course.path.endsAt', null)->has('course.path.startsAt')->where('course.path.nextSession', null)->where('course.selected.personalNote', null))->assertDontSee('PRIVATE TEACHER PLAN')->assertDontSee('Other private course');
        $this->get($path.'?node='.$lessons[0].'&locale=en')->assertOk()->assertInertia(fn (Assert $page) => $page->component('portal/learning-course')->where('course.selected.notes', 'Learner notes en')->missing('course.selected.activities')->has('course.tree', 4))->assertDontSee('PRIVATE TEACHER PLAN')->assertDontSee('Other private course');
        $this->get($path.'?node='.$lessons[1])->assertNotFound();
        $notePath = $path.'/lessons/'.$lessons[0].'/note';
        $this->get($path.'?node='.$lessons[0])->assertOk()->assertInertia(fn (Assert $page) => $page->where('course.selected.personalNote.revision', 0)->where('course.selected.personalNote.body', ''));
        $this->patchJson($notePath, ['body' => "<b>Private learner insight</b>\n- Next action", 'revision' => 0])->assertOk()->assertJsonPath('revision', 1);
        $this->get($path.'?node='.$lessons[0].'&locale=fr')->assertOk()->assertInertia(fn (Assert $page) => $page->where('course.selected.personalNote.body', "<b>Private learner insight</b>\n- Next action")->where('course.selected.personalNote.revision', 1));
        $this->patchJson($notePath, ['body' => 'Stale edit', 'revision' => 0])->assertUnprocessable();
        $this->patch($notePath, ['body' => str_repeat('PRIVATE', 2000), 'revision' => 1])->assertStatus(422)->assertSessionMissing('_old_input.body');
        $this->patchJson($path.'/lessons/'.$lessons[1].'/note', ['body' => 'Other lesson', 'revision' => 0])->assertNotFound();
        $this->actingAs($owner)->get($path.'?node='.$lessons[0])->assertNotFound();
        $this->actingAs($owner)->patchJson($notePath, ['body' => 'Other person', 'revision' => 1])->assertNotFound();
        $this->actingAs($learner)->get('/portal/learning')->assertOk()->assertDontSee('Private learner insight');
        $this->patchJson($notePath, ['body' => 'Updated privately', 'revision' => 1])->assertOk()->assertJsonPath('revision', 2);

        $this->post($path.'/lessons/'.$lessons[0].'/complete', ['locale' => 'en'])->assertRedirect();
        $this->get($path.'?node='.$lessons[0].'&locale=fr')->assertOk()->assertInertia(fn (Assert $page) => $page->where('course.selected.notes', 'Learner notes fr')->where('course.selected.completed', true)->where('course.completed', 1));
        $this->get($path.'?node='.$courses[0])->assertOk()->assertInertia(fn (Assert $page) => $page->where('course.path.nextLessonId', null)->where('course.completed', 1));
        $this->post($path.'/lessons/'.$lessons[0].'/complete', ['locale' => 'fr'])->assertRedirect();
        expect(DB::table('learning_progress')->where('grant_id', $grant->id)->count())->toBe(1);
        $other = User::factory()->create();
        $this->actingAs($other)->get($path)->assertNotFound();
        app(ChangeLearningGrant::class)->handle($org, $actor, $grant->id, 'suspend', 'Pause');
        $this->actingAs($learner)->get($path)->assertNotFound();
        $this->post($path.'/lessons/'.$lessons[0].'/complete', ['locale' => 'en'])->assertNotFound();
        $this->patchJson($notePath, ['body' => 'Denied', 'revision' => 2])->assertNotFound();
        $directory = app(LearnerDirectory::class);
        $measure = function () use ($directory, $learner) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $result = $directory->page($learner, 1, ['filter' => 'all']);

                return [$result, count(DB::getQueryLog())];
            } finally {
                DB::disableQueryLog();
            }
        };
        [$one, $small] = $measure();
        $otherOffering = app(CreateLearningOffering::class)->handle($org, $actor, $release->id, $courses[1], 'fr', 'self_paced', null, null, null);
        app(OpenLearningOffering::class)->handle($org, $actor, $otherOffering->id);
        $otherRegistration = app(RequestLearningRegistration::class)->handle($learner, $otherOffering->public_key);
        $otherGrant = app(DecideLearningRegistration::class)->handle($org, $actor, $otherRegistration->id, 'approve', null);
        [$two, $big] = $measure();
        expect($one['total'])->toBe(1)->and($two['total'])->toBe(2)->and($small)->toBe($big)->toBeLessThanOrEqual(8);
        $this->get('/portal/learning?locale=fr')->assertOk()->assertInertia(fn (Assert $page) => $page->where('learning.total', 1)->where('learning.rows.0.grantId', $otherGrant->id)->where('learning.featured.grantId', $otherGrant->id));
        app(ChangeLearningGrant::class)->handle($org, $actor, $grant->id, 'resume', 'Return');
        $this->get($path.'?node='.$lessons[0])->assertOk()->assertInertia(fn (Assert $page) => $page->where('course.selected.personalNote.body', 'Updated privately')->where('course.selected.personalNote.revision', 2));
        $this->patchJson($notePath, ['body' => '', 'revision' => 2])->assertOk()->assertJsonPath('body', '')->assertJsonPath('revision', 3);
        expect(DB::table('learning_lesson_notes')->where('grant_id', $grant->id)->value('body'))->toBe('');

    }
}
