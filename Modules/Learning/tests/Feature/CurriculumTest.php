<?php

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Access\Actions\BootstrapOrganization;
use Modules\Learning\Actions\CreateCurriculumNode;
use Modules\Learning\Actions\PublishCurriculumRelease;
use Modules\Learning\Actions\ReviewCurriculumTranslation;
use Modules\Learning\Actions\SaveCurriculumTranslation;
use Modules\Learning\Services\CurriculumWorkspace;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** @return array{Organization, Membership} */
function learningFixture(string $slug): array
{
    $owner = User::factory()->create();
    $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic learning', $slug);
    $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();

    return [$org, $actor];
}

it('installs the curriculum tables without installing a second account system', function (): void {
    expect(Schema::hasTable('learning_curriculum_nodes'))->toBeTrue()
        ->and(Schema::hasTable('learning_curriculum_translations'))->toBeTrue()
        ->and(Schema::hasTable('learning_curriculum_releases'))->toBeTrue();
});

it('shares a stable curriculum node across authored locales and freezes reviewed releases', function (): void {
    [$org, $actor] = learningFixture('learning-versions');
    $create = app(CreateCurriculumNode::class);
    $save = app(SaveCurriculumTranslation::class);
    $review = app(ReviewCurriculumTranslation::class);
    $publish = app(PublishCurriculumRelease::class);
    $programme = $create->handle($org, $actor, null, 'programme', 'en');
    $course = $create->handle($org, $actor, $programme->id, 'course', 'en');
    $module = $create->handle($org, $actor, $course->id, 'module', 'en');
    $unit = $create->handle($org, $actor, $module->id, 'unit', 'en');
    $lesson = $create->handle($org, $actor, $unit->id, 'lesson', 'en');
    foreach ([$programme, $course, $module, $unit, $lesson] as $node) {
        $en = $save->handle($org, $actor, $node->id, 'en', 0, 'Original '.$node->kind, 'Learning notes');
        $review->handle($org, $actor, $node->id, 'en', $en->revision);
        $fr = $save->handle($org, $actor, $node->id, 'fr', 0, 'Version française '.$node->kind, 'Notes');
        $review->handle($org, $actor, $node->id, 'fr', $fr->revision);
    }
    $release = $publish->handle($org, $actor, $programme->id, ['en', 'fr'], 0);
    $snapshot = $release->snapshot;
    expect(count($snapshot))->toBe(5)
        ->and($snapshot[4]['id'])->toBe($lesson->id)
        ->and($snapshot[4]['translations']['fr']['title'])->toBe('Version française lesson')
        ->and($release->revision)->toBe(1);
    $save->handle($org, $actor, $lesson->id, 'en', 1, 'Revised source', 'Updated notes');
    expect($release->fresh()->snapshot)->toBe($snapshot)
        ->and(DB::table('learning_curriculum_nodes')->where('organization_id', $org->id)->count())->toBe(5)
        ->and(DB::table('learning_curriculum_translations')->where('node_id', $lesson->id)->where('locale', 'fr')->value('state'))->toBe('needs_review');
    expect(fn () => $publish->handle($org, $actor, $programme->id, ['en', 'fr'], 1))->toThrow(ValidationException::class);
    expect(fn () => $save->handle($org, $actor, $lesson->id, 'en', 1, 'Stale', 'Notes'))->toThrow(ValidationException::class);
});

it('freezes authored framework, duration and competency tags with the reviewed lesson', function (): void {
    [$org, $actor] = learningFixture('learning-metadata');
    $create = app(CreateCurriculumNode::class);
    $save = app(SaveCurriculumTranslation::class);
    $review = app(ReviewCurriculumTranslation::class);
    $parent = null;
    foreach (['course', 'module', 'unit', 'lesson'] as $kind) {
        $node = $create->handle($org, $actor, $parent, $kind, 'en');
        $content = ['format' => 'plain', 'outcomes' => [], 'activities' => [], 'resources' => []];
        if ($kind === 'lesson') {
            $content['settings'] = ['framework' => 'test_teach_test', 'duration_minutes' => 25, 'competencies' => ['Information literacy', 'Source evaluation']];
        }
        $row = $save->handle($org, $actor, $node->id, 'en', 0, $kind, 'Notes', $content);
        $review->handle($org, $actor, $node->id, 'en', $row->revision);
        $parent = $node->id;
        if ($kind === 'course') {
            $root = $node->id;
        }
    }
    $release = app(PublishCurriculumRelease::class)->handle($org, $actor, $root, ['en'], 0);
    expect($release->snapshot[3]['translations']['en']['content']['settings'])->toBe($content['settings']);
    $bad = $content;
    $bad['settings']['framework'] = 'unrecognized';
    expect(fn () => $save->handle($org, $actor, $node->id, 'en', 1, 'Lesson', 'Notes', $bad))->toThrow(ValidationException::class);
    $bad = $content;
    $bad['settings']['duration_minutes'] = 1000;
    expect(fn () => $save->handle($org, $actor, $node->id, 'en', 1, 'Lesson', 'Notes', $bad))->toThrow(ValidationException::class);
    $workspace = app(CurriculumWorkspace::class)->selection($org, $root, $node->id, 'en');
    expect($workspace['selected']['translation']['content']['settings']['duration_minutes'])->toBe(25)->and($workspace['selected']['translation']['content']['settings']['competencies'][0])->toBe('Information literacy');
});

it('refuses invalid hierarchy and foreign parent identifiers before creating a node', function (): void {
    [$org, $actor] = learningFixture('learning-local');
    [$foreign, $other] = learningFixture('learning-foreign');
    $create = app(CreateCurriculumNode::class);
    $course = $create->handle($org, $actor, null, 'course', 'en');
    $foreignCourse = $create->handle($foreign, $other, null, 'course', 'en');
    expect(fn () => $create->handle($org, $actor, $course->id, 'lesson', 'en'))->toThrow(ValidationException::class)
        ->and(fn () => $create->handle($org, $actor, $foreignCourse->id, 'module', 'en'))->toThrow(ValidationException::class);
    expect(DB::table('learning_curriculum_nodes')->where('organization_id', $org->id)->count())->toBe(1);
});

it('does not allow ordinary members or a foreign administrator to author another tenant curriculum', function (): void {
    [$org, $actor] = learningFixture('learning-authority');
    [$foreign, $foreignActor] = learningFixture('learning-unrelated');
    $user = User::factory()->create();
    $member = Membership::query()->create(['organization_id' => $org->id, 'user_id' => $user->id, 'status' => 'active']);
    $create = app(CreateCurriculumNode::class);
    expect(fn () => $create->handle($org, $member, null, 'course', 'en'))->toThrow(AuthorizationException::class)
        ->and(fn () => $create->handle($org, $foreignActor, null, 'course', 'en'))->toThrow(AuthorizationException::class);
    expect(DB::table('learning_curriculum_nodes')->count())->toBe(0);
});

it('enforces the composite tenant parent constraint in the database', function (): void {
    [$org, $actor] = learningFixture('learning-fk-local');
    [$foreign, $foreignActor] = learningFixture('learning-fk-foreign');
    $root = app(CreateCurriculumNode::class)->handle($foreign, $foreignActor, null, 'course', 'en');
    expect(fn () => DB::table('learning_curriculum_nodes')->insert([
        'organization_id' => $org->id, 'parent_id' => $root->id, 'kind' => 'module',
        'source_locale' => 'en', 'position' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('refuses a child that would make the shared curriculum exceed its bounded display and release size', function (): void {
    [$org,$actor] = learningFixture('learning-bounded');
    $create = app(CreateCurriculumNode::class);
    $programme = $create->handle($org, $actor, null, 'programme', 'en');
    $rows = [];
    for ($i = 1; $i < 500; $i++) {
        $rows[] = ['organization_id' => $org->id, 'parent_id' => $programme->id, 'kind' => 'course', 'source_locale' => 'en', 'position' => $i, 'created_at' => now(), 'updated_at' => now()];
    }
    foreach (array_chunk($rows, 50) as $chunk) {
        DB::table('learning_curriculum_nodes')->insert($chunk);
    }
    $course = DB::table('learning_curriculum_nodes')->where('organization_id', $org->id)->where('kind', 'course')->value('id');
    expect(fn () => $create->handle($org, $actor, (int) $course, 'module', 'en'))->toThrow(ValidationException::class);
    expect(DB::table('learning_curriculum_nodes')->where('organization_id', $org->id)->count())->toBe(500);
});

it('freezes structured teaching content in each reviewed language without changing older releases', function (): void {
    [$org, $actor] = learningFixture('learning-teaching-content');
    $create = app(CreateCurriculumNode::class);
    $save = app(SaveCurriculumTranslation::class);
    $review = app(ReviewCurriculumTranslation::class);
    $publish = app(PublishCurriculumRelease::class);
    $parent = null;
    foreach (['course', 'module', 'unit', 'lesson'] as $kind) {
        $node = $create->handle($org, $actor, $parent, $kind, 'en');
        $translation = $save->handle($org, $actor, $node->id, 'en', 0, $kind, 'Plain original');
        $review->handle($org, $actor, $node->id, 'en', $translation->revision);
        $parent = $node->id;
        if ($kind === 'course') {
            $root = $node;
        }
    }
    $previous = $publish->handle($org, $actor, $root->id, ['en'], 0);
    $content = [
        'format' => 'rich',
        'outcomes' => [['level' => 'apply', 'text' => 'Create a safe worksheet']],
        'activities' => [['stage' => 'diagnose', 'minutes' => 5, 'text' => 'Identify prior knowledge'], ['stage' => 'practice', 'minutes' => 20, 'text' => 'Complete the guided exercise']],
        'resources' => [['kind' => 'document', 'title' => 'Reference', 'url' => 'https://example.org/worksheet.pdf']],
    ];
    $saved = $save->handle($org, $actor, $node->id, 'en', 1, 'Lesson', '<b>Practice</b>', $content);
    expect($saved->fresh()->content)->toBe($content);
    $review->handle($org, $actor, $node->id, 'en', 2);
    $next = $publish->handle($org, $actor, $root->id, ['en'], 1);
    expect($next->snapshot[3]['translations']['en']['content'])->toBe($content)
        ->and($previous->fresh()->snapshot[3]['translations']['en']['notes'])->toBe('Plain original')
        ->and($previous->snapshot[3]['translations']['en'])->not->toHaveKey('content');
    $unsafe = $content;
    $unsafe['resources'][0]['url'] = 'javascript:alert(1)';
    expect(fn () => $save->handle($org, $actor, $node->id, 'en', 2, 'Lesson', 'Notes', $unsafe))->toThrow(ValidationException::class);
    expect($saved->fresh()->revision)->toBe(2);
});
