<?php

namespace Modules\Learning\Database\Seeders;

use App\Contracts\Learning\ClientLearning;
use App\Contracts\Media\DemoLearningAssets;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\Seeding\DemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Learning\Actions\CreateCurriculumNode;
use Modules\Learning\Actions\CreateLearningOffering;
use Modules\Learning\Actions\DecideLearningRegistration;
use Modules\Learning\Actions\IssueLearningCredential;
use Modules\Learning\Actions\MarkLearningAttempt;
use Modules\Learning\Actions\OpenLearningOffering;
use Modules\Learning\Actions\PublishCurriculumRelease;
use Modules\Learning\Actions\PublishLearningAssessment;
use Modules\Learning\Actions\RecordLearningAttendance;
use Modules\Learning\Actions\RecordLearningCompletion;
use Modules\Learning\Actions\ReleaseLearningGrade;
use Modules\Learning\Actions\RequestLearningRegistration;
use Modules\Learning\Actions\ReviewCurriculumTranslation;
use Modules\Learning\Actions\SaveCurriculumTranslation;
use Modules\Learning\Actions\SaveLearningAssessment;
use Modules\Learning\Actions\ScheduleLearningSession;
use Modules\Learning\Actions\SetLearningCompletionPolicy;
use Modules\Learning\Actions\StartLearningAttempt;
use Modules\Learning\Actions\SubmitLearningAttempt;
use Modules\Learning\Jobs\BuildLearningCredential;

/** Synthetic cross-module journey fixtures, never production content. */
final class LearningDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        DemoData::assertAllowed();
        $org = Organization::query()->where('slug', 'elcomware-studio')->first();
        $owner = User::query()->where('email', 'test@example.com')->first();
        if ($org === null || $owner === null) {
            return;
        }
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->where('status', 'active')->first();
        if ($actor === null || DB::table('learning_curriculum_nodes')->where('organization_id', $org->id)->exists()) {
            // Never overwrite an existing learning workspace.
            return;
        }
        $media = app(DemoLearningAssets::class)->prepare($org, $actor);
        if ($media === []) {
            return;
        }
        $client = User::query()->where('email', 'client@lome-academy.example')->first() ?? $this->learner('Demo client learner', 'client@lome-academy.example');
        $learners = [$client, $this->learner('Maya Adebayo', 'learning-demo-maya@elcomware.test'), $this->learner('Idris Mensah', 'learning-demo-idris@elcomware.test')];

        $credentials = [];
        $verificationOrigin = rtrim((string) (config('learning.verification_base_url') ?: config('app.url')), '/');
        $verificationHost = parse_url($verificationOrigin, PHP_URL_HOST);
        $localVerification = is_string($verificationHost) && (in_array($verificationHost, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($verificationHost, '.test'));
        DB::transaction(function () use ($org, $actor, $learners, $media, $localVerification, &$credentials): void {
            Organization::query()->whereKey($org->id)->lockForUpdate()->firstOrFail();
            if (DB::table('learning_curriculum_nodes')->where('organization_id', $org->id)->exists()) {
                return;
            }
            foreach ($this->courses() as $index => $course) {
                $root = $this->node($org, $actor, null, 'programme', $course['title'], $course['summary'], $media[$course['cover']]);
                $courseId = $this->node($org, $actor, $root, 'course', $course['title'], $course['summary'], $media[$course['cover']]);
                $module = $this->node($org, $actor, $courseId, 'module', $course['module'], $course['summary']);
                $unit = $this->node($org, $actor, $module, 'unit', $course['unit'], $course['summary']);
                $ids = [];
                foreach ($course['lessons'] as $lessonIndex => $lesson) {
                    $resource = $index === 1 && $lessonIndex === 1 ? $media['source-review.webm'] : null;
                    $ids[] = $this->node($org, $actor, $unit, 'lesson', $lesson['title'], $lesson['notes'], null, $lesson['outcome'], $resource);
                }
                $release = app(PublishCurriculumRelease::class)->handle($org, $actor, $root, ['en', 'fr'], 0);
                $definition = $this->assessment($course['title'], $course['question'], $course['choices'], $course['prompt']);
                $assessment = app(SaveLearningAssessment::class)->handle($org, $actor, $release->id, $ids[2], null, 0, $definition);
                $version = app(PublishLearningAssessment::class)->handle($org, $actor, $assessment->id, $assessment->revision);
                $offering = app(CreateLearningOffering::class)->handle($org, $actor, $release->id, $courseId, $index === 2 ? 'fr' : 'en', 'cohort', 12, now()->subDay(), now()->addDays(10 + $index * 7));
                app(SetLearningCompletionPolicy::class)->handle($org, $actor, $offering->id, 'summative');
                app(OpenLearningOffering::class)->handle($org, $actor, $offering->id);

                $grants = [];
                foreach ($learners as $number => $learner) {
                    $registration = app(RequestLearningRegistration::class)->handle($learner, $offering->public_key);
                    $grant = app(DecideLearningRegistration::class)->handle($org, $actor, $registration->id, 'approve', null);
                    $grants[] = $grant;
                    $finishes = $number === 1 || ($number === 0 && $index === 0);
                    $count = $finishes ? 3 : ($number === 0 ? 2 : 1);
                    foreach (array_slice($ids, 0, $count) as $id) {
                        app(ClientLearning::class)->complete($learner, $grant->id, $id, null);
                    }
                    if ($number < 2) {
                        $attempt = app(StartLearningAttempt::class)->handle($learner, $grant->id, $version->id, $offering->locale);
                        app(SubmitLearningAttempt::class)->handle($learner, $grant->id, $attempt->id, ['choice' => ['a'], 'reflection' => $offering->locale === 'fr' ? 'Je vérifierai les preuves, puis je partagerai une action mesurable.' : 'I will check the evidence, then share a measurable next action.']);
                        if ($finishes) {
                            app(MarkLearningAttempt::class)->handle($org, $actor, $attempt->id, ['reflection' => ['reason' => 8000]], 'Clear reasoning and a practical next step.');
                            app(ReleaseLearningGrade::class)->handle($org, $actor, $attempt->id);
                            $record = app(RecordLearningCompletion::class)->handle($org, $actor, $grant->id);
                            if ($localVerification && $index === 0 && $number === 0) {
                                $credentials[] = app(IssueLearningCredential::class)->handle($org, $actor, $record->id)->id;
                            }
                        }
                    }
                    if ($number === 0 && $index === 1) {
                        app(ClientLearning::class)->saveNote($learner, $grant->id, $ids[1], "<b>Key takeaways:</b>\n- Check the source, date and purpose.\n- Compare evidence before sharing.", 0);
                    }
                }

                // This one observed session is a synthetic already-running fixture,
                // not a fabricated series of historic percentages.
                $now = now('Africa/Lome');
                $session = DB::table('learning_sessions')->insertGetId(['organization_id' => $org->id, 'offering_id' => $offering->id, 'titles' => json_encode(['en' => 'Practice workshop', 'fr' => 'Atelier pratique'], JSON_THROW_ON_ERROR), 'local_day' => $now->subMinutes(5)->toDateString(), 'timezone' => 'Africa/Lome', 'starts_at' => $now->subMinutes(5), 'ends_at' => $now->addMinutes(55), 'mode' => 'in_person', 'location' => 'Training room', 'state' => 'scheduled', 'revision' => 1, 'created_by' => $actor->id, 'created_at' => $now, 'updated_at' => $now]);
                foreach ($grants as $n => $grant) {
                    app(RecordLearningAttendance::class)->record($org, $actor, $session, $grant->id, 0, $n === 2 && $index > 0 ? 'absent' : 'attended', null);
                }
                if ($index === 1) {
                    $selfPaced = app(CreateLearningOffering::class)->handle($org, $actor, $release->id, $courseId, 'fr', 'self_paced', null, null, null);
                    app(SetLearningCompletionPolicy::class)->handle($org, $actor, $selfPaced->id, 'summative');
                    app(OpenLearningOffering::class)->handle($org, $actor, $selfPaced->id);
                    $reg = app(RequestLearningRegistration::class)->handle($learners[2], $selfPaced->public_key);
                    app(DecideLearningRegistration::class)->handle($org, $actor, $reg->id, 'approve', null);
                }
                foreach ([2, 5] as $day) {
                    app(ScheduleLearningSession::class)->save($org, $actor, $offering->id, null, 0, ['en' => 'Applied practice', 'fr' => 'Application pratique'], now('Africa/Lome')->addDays($day)->toDateString(), '10:00', '11:00', 'Africa/Lome', 'in_person', 'Training room', null);
                }
            }
        });
        foreach ($credentials as $id) {
            // The job is idempotent; the demo must render the local PDF now,
            // even if the local worker has not been started yet.
            app()->call([new BuildLearningCredential($id), 'handle']);
        }
    }

    private function learner(string $name, string $email): User
    {
        return User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => Hash::make('password'), 'email_verified_at' => now()]);
    }

    /** @param array{en:string,fr:string} $title
     * @param  array{en:string,fr:string}  $notes
     * @param  array{en:string,fr:string}|null  $outcome
     */
    private function node(Organization $org, Membership $actor, ?int $parent, string $kind, array $title, array $notes, ?int $cover = null, ?array $outcome = null, ?int $video = null): int
    {
        $node = app(CreateCurriculumNode::class)->handle($org, $actor, $parent, $kind, 'en');
        foreach (['en', 'fr'] as $locale) {
            $content = ['format' => 'plain', 'outcomes' => $outcome === null ? [] : [['level' => 'apply', 'text' => $outcome[$locale]]], 'activities' => $outcome === null ? [] : [['stage' => 'practice', 'minutes' => 15, 'text' => $outcome[$locale]]], 'resources' => []];
            if ($cover !== null) {
                $content['cover'] = ['item_id' => $cover, 'title' => $title[$locale]];
            }
            if ($video !== null) {
                $content['native_resources'] = [['item_id' => $video, 'title' => $locale === 'fr' ? 'Évaluer une source' : 'Review the source', 'transcript' => $locale === 'fr' ? 'Qui a écrit cette source ? Quand ? Pourquoi ?' : 'Who wrote the source? When? Why?', 'captions' => [['locale' => 'en', 'vtt' => "WEBVTT\n\n00:00:00.000 --> 00:00:07.900\nWho wrote the source? When? Why?\n"], ['locale' => 'fr', 'vtt' => "WEBVTT\n\n00:00:00.000 --> 00:00:07.900\nQui a écrit cette source ? Quand ? Pourquoi ?\n"]]]];
            }
            $translation = app(SaveCurriculumTranslation::class)->handle($org, $actor, $node->id, $locale, 0, $title[$locale], $notes[$locale], $content);
            app(ReviewCurriculumTranslation::class)->handle($org, $actor, $node->id, $locale, $translation->revision);
        }

        return $node->id;
    }

    /** @param array{en:string,fr:string} $title
     * @param  array{en:string,fr:string}  $question
     * @param  list<array{en:string,fr:string}>  $choices
     * @param  array{en:string,fr:string}  $prompt
     * @return array<string,mixed>
     */
    private function assessment(array $title, array $question, array $choices, array $prompt): array
    {
        return ['titles' => ['en' => $title['en'].' assessment', 'fr' => 'Évaluation : '.$title['fr']], 'instructions' => ['en' => 'Choose the best response and explain your reasoning.', 'fr' => 'Choisissez la meilleure réponse et expliquez votre raisonnement.'], 'kind' => 'summative', 'max_attempts' => 2, 'time_limit_minutes' => 30, 'pass_threshold' => 7000, 'feedback' => 'reviewed', 'sections' => [['id' => 'main', 'weight' => 10000, 'titles' => ['en' => 'Apply your learning', 'fr' => 'Appliquer les acquis'], 'questions' => [
            ['id' => 'choice', 'type' => 'single', 'weight' => 5000, 'prompts' => $question, 'choices' => [['id' => 'a', 'labels' => $choices[0]], ['id' => 'b', 'labels' => $choices[1]]], 'correct' => ['a'], 'rubric' => []],
            ['id' => 'reflection', 'type' => 'rich', 'weight' => 5000, 'prompts' => $prompt, 'choices' => [], 'correct' => [], 'rubric' => [['id' => 'reason', 'weight' => 10000, 'labels' => ['en' => 'Clear and practical reasoning', 'fr' => 'Raisonnement clair et pratique']]]],
        ]]]];
    }

    /** @return list<array{title:array{en:string,fr:string},summary:array{en:string,fr:string},cover:string,module:array{en:string,fr:string},unit:array{en:string,fr:string},lessons:list<array{title:array{en:string,fr:string},notes:array{en:string,fr:string},outcome:array{en:string,fr:string}}>,question:array{en:string,fr:string},choices:list<array{en:string,fr:string}>,prompt:array{en:string,fr:string}}> */
    private function courses(): array
    {
        $file = file_get_contents(__DIR__.'/data/curricula.json');
        if ($file === false) {
            throw new \RuntimeException('Learning demo curriculum missing.');
        }

        return json_decode($file, true, flags: JSON_THROW_ON_ERROR);
    }
}
