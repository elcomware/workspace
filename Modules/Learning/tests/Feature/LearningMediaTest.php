<?php

use App\Contracts\Media\MediaSpaceDefinition;
use App\Contracts\Media\MediaSpaces;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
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
use Modules\Learning\Services\LearningCaptionTracks;
use Modules\Learning\Services\LearningPlayer;
use Tests\TestCase;

final class LearningMediaTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_resources_are_pinned_only_from_learning_space(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic author', 'learning-media-author');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        app(MediaSpaces::class)->syncOrganizationSpaces($org->id, $actor->id);
        $space = DB::table('media_libraries')->where('organization_id', $org->id)->where('code', 'learning')->first();
        expect($space)->not->toBeNull()->and($space->visibility)->toBe('private');
        $folder = DB::table('media_folders')->where('library_id', $space->id)->first();
        $this->actingAs($owner)->post('/media/'.$space->id.'/items', ['folder_id' => $folder->id, 'title' => 'Practice illustration', 'file' => UploadedFile::fake()->image('practice.png', 300, 200)])->assertRedirect();
        $item = DB::table('media_items')->where('library_id', $space->id)->first();
        $version = DB::table('media_versions')->where('id', $item->current_version_id)->first();
        $create = app(CreateCurriculumNode::class);
        $save = app(SaveCurriculumTranslation::class);
        $review = app(ReviewCurriculumTranslation::class);
        $parent = null;
        foreach (['course', 'module', 'unit', 'lesson'] as $kind) {
            $node = $create->handle($org, $actor, $parent, $kind, 'en');
            $row = $save->handle($org, $actor, $node->id, 'en', 0, $kind, 'Notes');
            $review->handle($org, $actor, $node->id, 'en', $row->revision);
            $parent = $node->id;
            if ($kind === 'course') {
                $root = $node;
            }
        }
        $content = ['format' => 'plain', 'outcomes' => [], 'activities' => [], 'resources' => [], 'native_resources' => [['item_id' => $item->id, 'title' => 'Practice illustration']]];
        $cover = ['format' => 'plain', 'outcomes' => [], 'activities' => [], 'resources' => [], 'cover' => ['item_id' => $item->id, 'title' => 'Course artwork']];
        $rootSaved = $save->handle($org, $actor, $root->id, 'en', 1, 'Course', 'Notes', $cover);
        expect($rootSaved->content['cover']['asset_id'])->toBe((int) $version->asset_id);
        $review->handle($org, $actor, $root->id, 'en', 2);
        $badCover = $cover;
        $badCover['cover']['version_id'] = $version->id + 100;
        expect(fn () => $save->handle($org, $actor, $root->id, 'en', 2, 'Course', 'Notes', $badCover))->toThrow(ValidationException::class);
        expect(fn () => $save->handle($org, $actor, $node->id, 'en', 1, 'Lesson', 'Notes', $cover))->toThrow(ValidationException::class);
        $saved = $save->handle($org, $actor, $node->id, 'en', 1, 'Lesson', 'Notes', $content);
        $resource = $saved->content['native_resources'][0];
        $french = $save->handle($org, $actor, $node->id, 'fr', 0, 'Leçon traduite', 'Notes', $saved->content);
        expect($french->content['native_resources'][0]['asset_id'])->toBe($resource['asset_id'])->and($french->content['native_resources'][0]['version_id'])->toBe($resource['version_id']);

        expect($resource['version_id'])->toBe((int) $version->id)->and($resource['asset_id'])->toBe((int) $version->asset_id);
        $review->handle($org, $actor, $node->id, 'en', 2);
        $release = app(PublishCurriculumRelease::class)->handle($org, $actor, $root->id, ['en'], 0);
        $withoutCover = $cover;
        $withoutCover['cover'] = null;
        $removed = $save->handle($org, $actor, $root->id, 'en', 2, 'Course', 'Notes', $withoutCover);
        expect($removed->content['cover'])->toBeNull();
        expect($release->snapshot[0]['translations']['en']['content']['cover']['asset_id'])->toBe((int) $version->asset_id);
        expect($release->snapshot[3]['translations']['en']['content']['native_resources'][0])->toBe($resource)
            ->and(DB::table('media_attachments')->where('organization_id', $org->id)->where('mediable_type', 'learning_curriculum_release')->where('mediable_id', $release->id)->where('version_id', $version->id)->exists())->toBeTrue();
        $forged = $content;
        $forged['native_resources'][0]['version_id'] = $version->id + 100;
        expect(fn () => $save->handle($org, $actor, $node->id, 'en', 2, 'Lesson', 'Notes', $forged))->toThrow(ValidationException::class);
        $brand = DB::table('media_libraries')->where('organization_id', $org->id)->where('code', 'brand')->first();
        $folder = DB::table('media_folders')->where('library_id', $brand->id)->first();
        $this->post('/media/'.$brand->id.'/items', ['folder_id' => $folder->id, 'title' => 'Another space', 'file' => UploadedFile::fake()->image('brand.png', 400, 300)])->assertRedirect();
        $foreignItem = DB::table('media_items')->where('library_id', $brand->id)->first();
        $content['native_resources'] = [['item_id' => $foreignItem->id, 'title' => 'Unauthorized']];
        expect(fn () => $save->handle($org, $actor, $node->id, 'en', 2, 'Lesson', 'Notes', $content))->toThrow(ValidationException::class);
        expect($saved->fresh()->revision)->toBe(2);
        $content['native_resources'] = [];
        $save->handle($org, $actor, $node->id, 'en', 2, 'Lesson', 'Notes', $content);
        expect(DB::table('media_attachments')->where('mediable_type', 'learning_curriculum_translation')->where('mediable_id', $saved->id)->count())->toBe(0)
            ->and($release->fresh()->snapshot[3]['translations']['en']['content']['native_resources'][0])->toBe($resource)
            ->and(DB::table('media_attachments')->where('mediable_type', 'learning_curriculum_release')->where('mediable_id', $release->id)->count())->toBe(1);
        $offering = app(CreateLearningOffering::class)->handle($org, $actor, $release->id, $root->id, 'en', 'self_paced', null, null, null);
        app(OpenLearningOffering::class)->handle($org, $actor, $offering->id);
        $learner = User::factory()->create();
        $registration = app(RequestLearningRegistration::class)->handle($learner, $offering->public_key);
        $grant = app(DecideLearningRegistration::class)->handle($org, $actor, $registration->id, 'approve', null);
        $coverUrl = '/portal/learning/'.$grant->id.'/cover';
        $staffCoverUrl = '/work/'.$org->slug.'/learning/releases/'.$release->id.'/cover/'.$root->id.'?locale=en';
        $staffCover = $this->actingAs($owner)->get($staffCoverUrl)->assertOk()->assertHeader('Content-Type', 'image/png');
        expect(strlen($staffCover->streamedContent()))->toBeGreaterThan(0);
        $this->actingAs($learner)->get($staffCoverUrl)->assertNotFound();
        $image = $this->get($coverUrl)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('Content-Disposition', 'inline');
        expect(strlen($image->streamedContent()))->toBeGreaterThan(0);
        $this->get('/portal/learning')->assertInertia(fn ($page) => $page->where('learning.rows.0.coverUrl', $coverUrl));
        $this->get($coverUrl.'?locale=fr')->assertNotFound();
        $this->actingAs(User::factory()->create())->get($coverUrl)->assertNotFound();
        $this->actingAs($learner);
        $url = '/portal/learning/'.$grant->id.'/lessons/'.$node->id.'/resources/0?locale=en';
        $this->actingAs($learner)->get('/media/items/'.$item->id.'/download')->assertNotFound();
        $this->get(str_replace('?locale=en', '/play?locale=en', $url))->assertNotFound();
        $response = $this->get($url)->assertOk()->assertDownload('practice.png');
        expect(strlen($response->streamedContent()))->toBeGreaterThan(0);
        $this->get('/portal/learning/'.$grant->id.'/lessons/'.$node->id.'/resources/1?locale=en')->assertNotFound();
        $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
        $pendingStream = $this->actingAs($learner)->get($url)->assertOk();
        $pendingCover = $this->get($coverUrl)->assertOk();
        app(ChangeLearningGrant::class)->handle($org, $actor, $grant->id, 'suspend', 'Pause');
        expect($pendingStream->streamedContent())->toBe('')->and($pendingCover->streamedContent())->toBe('');
        $this->get($url)->assertNotFound();
        $this->get($coverUrl)->assertNotFound();

    }

    public function test_only_access_administrator_can_provision_learning_media(): void
    {
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Learning media setup', 'learning-media-setup');
        $staff = User::factory()->create();
        Membership::query()->create(['organization_id' => $org->id, 'user_id' => $staff->id, 'status' => 'active']);
        $route = "/work/{$org->slug}/learning/media/prepare";
        $this->actingAs($staff)->post($route)->assertForbidden();
        $this->actingAs($owner)->post($route)->assertRedirect();
        $this->actingAs($owner)->post($route)->assertRedirect();
        expect(DB::table('media_libraries')->where('organization_id', $org->id)->where('code', 'learning')->count())->toBe(1);
    }

    public function test_setup_refuses_a_colliding_non_learning_space(): void
    {
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Media collision', 'learning-media-collision');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->firstOrFail();
        $spaceId = app(MediaSpaces::class)->ensureSpace($org->id, $actor->id, new MediaSpaceDefinition('learning', 'Other space', 'core', publicCapable: true));
        $this->actingAs($owner)->postJson("/work/{$org->slug}/learning/media/prepare")->assertUnprocessable();
        $space = DB::table('media_libraries')->where('id', $spaceId)->first();
        expect($space->module)->toBe('core')->and($space->visibility)->toBe('public-capable');
    }

    public function test_private_native_playback_is_pinned_and_supports_single_byte_ranges(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        Storage::fake('public');
        $owner = User::factory()->create();
        $org = app(BootstrapOrganization::class)->handle($owner, 'Synthetic playback', 'learning-playback');
        $actor = Membership::query()->where('organization_id', $org->id)->where('user_id', $owner->id)->sole();
        app(MediaSpaces::class)->syncOrganizationSpaces($org->id, $actor->id);
        $space = DB::table('media_libraries')->where('organization_id', $org->id)->where('code', 'learning')->sole();
        $folder = DB::table('media_folders')->where('library_id', $space->id)->first();
        $this->actingAs($owner);
        $resources = [];
        foreach (['webm', 'mp3'] as $extension) {
            $name = 'playback-test.'.$extension;
            $file = new UploadedFile(__DIR__.'/../Fixtures/'.$name, $name, null, null, true);
            $this->post('/media/'.$space->id.'/items', ['folder_id' => $folder->id, 'title' => 'Playback '.$extension, 'file' => $file])->assertRedirect()->assertSessionHasNoErrors();
            $item = DB::table('media_items')->where('library_id', $space->id)->where('title', 'Playback '.$extension)->sole();
            $resource = ['item_id' => $item->id, 'title' => 'Media '.$extension, 'transcript' => 'Synthetic transcript'];
            if ($extension === 'webm') {
                $resource['captions'] = [
                    ['locale' => 'en', 'vtt' => "WEBVTT\n\n00:00:00.000 --> 00:00:02.000\nSynthetic test caption\n"],
                    ['locale' => 'fr', 'vtt' => "WEBVTT\n\n00:00:00.000 --> 00:00:02.000\nSous-titre de test\n"],
                ];
            }
            $resources[] = $resource;
        }
        $parent = null;
        $prerequisite = null;
        foreach (['course', 'module', 'unit', 'lesson'] as $kind) {
            if ($kind === 'lesson') {
                $prior = app(CreateCurriculumNode::class)->handle($org, $actor, $parent, 'lesson', 'en');
                $priorTranslation = app(SaveCurriculumTranslation::class)->handle($org, $actor, $prior->id, 'en', 0, 'First lesson', 'Prerequisite notes');
                app(ReviewCurriculumTranslation::class)->handle($org, $actor, $prior->id, 'en', $priorTranslation->revision);
                $prerequisite = $prior->id;
            }
            $node = app(CreateCurriculumNode::class)->handle($org, $actor, $parent, $kind, 'en');
            $content = $kind === 'lesson' ? ['format' => 'plain', 'outcomes' => [], 'activities' => [], 'resources' => [], 'native_resources' => $resources, 'settings' => ['prerequisites' => [$prerequisite]]] : null;
            if ($kind === 'lesson') {
                $invalid = $content;
                $invalid['native_resources'][1]['captions'] = $resources[0]['captions'];
                expect(fn () => app(SaveCurriculumTranslation::class)->handle($org, $actor, $node->id, 'en', 0, $kind, 'Notes', $invalid))->toThrow(ValidationException::class);
            }
            $row = app(SaveCurriculumTranslation::class)->handle($org, $actor, $node->id, 'en', 0, $kind, 'Notes', $content);
            app(ReviewCurriculumTranslation::class)->handle($org, $actor, $node->id, 'en', $row->revision);
            $parent = $node->id;
            if ($kind === 'course') {
                $root = $node->id;
            }
        }
        $previewPath = '/work/'.$org->slug.'/learning/nodes/'.$node->id.'/resources/0/preview?locale=en&revision=1';
        $this->get('/work/'.$org->slug.'/learning/curriculum?root='.$root.'&node='.$node->id)->assertOk()->assertInertia(fn ($p) => $p->where('selected.previewResources.0.url', $previewPath)->where('selected.previewResources.0.kind', 'video'));
        $this->get($previewPath, ['Range' => 'bytes=0-7'])->assertStatus(206)->assertHeader('Content-Type', 'video/webm');
        $this->get(str_replace('revision=1', 'revision=2', $previewPath))->assertNotFound();
        $release = app(PublishCurriculumRelease::class)->handle($org, $actor, $root, ['en'], 0);
        $offering = app(CreateLearningOffering::class)->handle($org, $actor, $release->id, $root, 'en', 'self_paced', null, null, null);
        app(OpenLearningOffering::class)->handle($org, $actor, $offering->id);
        $learner = User::factory()->create();
        $registration = app(RequestLearningRegistration::class)->handle($learner, $offering->public_key);
        $grant = app(DecideLearningRegistration::class)->handle($org, $actor, $registration->id, 'approve', null);
        $base = '/portal/learning/'.$grant->id.'/lessons/'.$node->id.'/resources/';
        $this->actingAs($learner)->get($previewPath)->assertNotFound();
        $this->get('/portal/learning/'.$grant->id.'?node='.$node->id)->assertNotFound();
        $this->get($base.'0?locale=en')->assertNotFound();
        $this->get($base.'0/play?locale=en', ['Range' => 'bytes=0-7'])->assertNotFound();
        $this->get($base.'0/captions/1?locale=en')->assertNotFound();
        expect(app(LearningPlayer::class)->complete($learner, $grant->id, $prerequisite, 'en'))->toBeTrue();
        $this->actingAs($learner)->get('/portal/learning/'.$grant->id.'?node='.$node->id)->assertOk()
            ->assertInertia(fn ($p) => $p->where('course.selected.nativeResources.0.playback.kind', 'video')->where('course.selected.nativeResources.1.playback.kind', 'audio')->where('course.selected.nativeResources.0.playback.url', $base.'0/play?locale=en'));
        $captions = $base.'0/captions/1?locale=en';
        $this->get('/portal/learning/'.$grant->id.'?node='.$node->id)->assertOk()->assertInertia(fn ($p) => $p->where('course.selected.nativeResources.0.tracks.1.locale', 'fr')->where('course.selected.nativeResources.0.tracks.1.url', $captions)->missing('course.selected.nativeResources.0.tracks.1.vtt'));
        $this->get($captions)->assertOk()->assertHeader('Content-Type', 'text/vtt; charset=UTF-8')->assertSee('Sous-titre de test');
        $this->get($base.'1/captions/0?locale=en')->assertNotFound();
        $this->get($base.'0/captions/2?locale=en')->assertNotFound();
        $this->actingAs(User::factory()->create())->get($captions)->assertNotFound();
        $this->actingAs($learner);
        $media = $base.'0/play?locale=en';
        $video = file_get_contents(__DIR__.'/../Fixtures/playback-test.webm');
        if ($video === false) {
            throw new RuntimeException('Missing generated video fixture.');
        }
        $response = $this->get($media, ['Range' => 'bytes=0-7'])->assertStatus(206)->assertHeader('Content-Range', 'bytes 0-7/'.strlen($video))->assertHeader('Content-Type', 'video/webm')->assertHeader('Accept-Ranges', 'bytes');
        expect($response->streamedContent())->toBe(substr($video, 0, 8));
        $response = $this->get($media, ['Range' => 'bytes=-10'])->assertStatus(206);
        expect($response->streamedContent())->toBe(substr($video, -10));
        $this->get($media, ['Range' => 'bytes=0-1,3-4'])->assertStatus(416)->assertHeader('Content-Range', 'bytes */'.strlen($video));
        $this->get($media, ['Range' => 'bytes=999999-'])->assertStatus(416);
        $response = $this->get($media)->assertOk()->assertHeader('Content-Length', (string) strlen($video))->assertHeader('Content-Disposition', 'inline');
        expect($response->streamedContent())->toBe($video);
        $this->get($base.'1/play?locale=en')->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
        $this->get($media.'&x=1', ['Range' => 'bytes=0-7'])->assertStatus(206);
        $this->get($base.'2/play?locale=en')->assertNotFound();
        $this->get($base.'0/play?locale=fr')->assertNotFound();
        $this->actingAs(User::factory()->create())->get($media, ['Range' => 'bytes=0-7'])->assertNotFound();
        $pending = $this->actingAs($learner)->get($media, ['Range' => 'bytes=0-7'])->assertStatus(206);
        app(ChangeLearningGrant::class)->handle($org, $actor, $grant->id, 'suspend', 'Pause');
        expect($pending->streamedContent())->toBe('');
        $this->get($media, ['Range' => 'bytes=0-7'])->assertNotFound();
        $this->get($captions)->assertNotFound();
    }

    public function test_caption_cues_are_normalized_and_invalid_tracks_refused(): void
    {
        $tracks = app(LearningCaptionTracks::class);
        $good = [['locale' => 'fr-FR', 'vtt' => "WEBVTT\r\n\r\n1\r\n00:00.000 --> 00:02.000\r\nBonjour\r\n"]];
        expect($tracks->validate($good))->toBe([['locale' => 'fr-fr', 'vtt' => "WEBVTT\n\n00:00:00.000 --> 00:00:02.000\nBonjour\n"]]);
        foreach ([
            [['locale' => 'en', 'vtt' => "WEBVTT\n\n00:02.000 --> 00:01.000\nInvalid interval"]],
            [['locale' => 'en', 'vtt' => "WEBVTT\n\nSTYLE\n::cue { color: red; }"]],
            [['locale' => 'en', 'vtt' => "WEBVTT\n\n00:01.000 --> 00:02.000\n<b>HTML</b>"]],
            [['locale' => 'fr', 'vtt' => $good[0]['vtt']], ['locale' => 'fr', 'vtt' => $good[0]['vtt']]],
        ] as $bad) {
            expect(fn () => $tracks->validate($bad))->toThrow(ValidationException::class);
        }
    }
}
