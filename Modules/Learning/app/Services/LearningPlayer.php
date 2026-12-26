<?php

namespace Modules\Learning\Services;

use App\Contracts\Calendar\CalendarWindow;
use App\Contracts\Learning\ClientLearning;
use App\Contracts\Media\MediaAssets;
use App\Contracts\Media\PlayableMedia;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Learning\Models\CurriculumRelease;
use Modules\Learning\Models\LearningAssessmentVersion;
use Modules\Learning\Models\LearningCompletionRecord;
use Modules\Learning\Models\LearningGrant;
use Modules\Learning\Models\LearningOffering;
use Modules\Learning\Models\LearningRegistration;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class LearningPlayer implements ClientLearning
{
    public function __construct(private LearnerAccess $access, private MediaAssets $media, private CompletionEvidence $completion, private CredentialDirectory $credentials, private LearningTranscript $transcripts, private LearningAgenda $agenda, private CourseCovers $covers, private LearnerDirectory $directory, private PersonalLessonNotes $notes) {}

    public function available(User $user): bool
    {
        return $user->hasVerifiedEmail() && LearningRegistration::query()->where('user_id', $user->id)->exists();
    }

    public function agenda(User $user, CalendarWindow $window, string $timezone): array
    {
        return $this->agenda->load($user, $window, $timezone);
    }

    public function session(User $user, int $grantId, int $sessionId): ?array
    {
        return $this->agenda->session($user, $grantId, $sessionId);
    }

    public function page(User $user, int $page, array $filters = []): array
    {
        $result = $this->directory->page($user, $page, $filters);
        if ($filters === [] || ! $user->hasVerifiedEmail()) {
            return $result;
        }
        $zone = in_array($user->timezone, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true) ? $user->timezone : 'UTC';
        $agenda = $this->agenda->load($user, new CalendarWindow(now($zone)->toDateString(), now($zone)->addDays(30)->toDateString()), $zone);
        $future = collect($agenda['entries'])->filter(fn ($entry) => $entry['kind'] === 'learning' && $entry['status'] === 'scheduled' && Carbon::parse($entry['startUtc']) >= now());
        $result['summary']['upcoming'] = $future->count();
        $result['summary']['timezone'] = $zone;
        $result['summary']['truncated'] = $agenda['truncated'];
        $result['nextSession'] = $future->first();
        $result['nextDeadline'] = collect($agenda['entries'])->first(fn ($entry) => $entry['kind'] === 'goal' && $entry['status'] === 'pending');
        $result['nextLesson'] = null;
        $result['results'] = null;
        $featured = $result['featured'];
        if ($featured !== null && $featured['grantId'] !== null) {
            $scope = $this->scope($user, $featured['grantId'], $featured['locale']);
            if ($scope !== null) {
                [$grant, , , $nodes, $locale] = $scope;
                $notes = $nodes[0]['translations'][$locale]['notes'] ?? '';
                $result['featured']['description'] = mb_strimwidth(trim(preg_replace('/\s+/u', ' ', strip_tags($notes)) ?? ''), 0, 200, '…');
                $done = array_values(DB::table('learning_progress')->where('organization_id', $grant->organization_id)->where('grant_id', $grant->id)->pluck('node_id')->map(fn ($id) => (int) $id)->all());
                $next = $this->nextLesson($nodes, $done);
                if ($next !== null) {
                    $result['nextLesson'] = ['title' => $next['translations'][$locale]['title'], 'nodeId' => $next['id']];
                }
                $result['results'] = $this->transcripts->summary($grant);
            }
        }

        if ($result['completed'] !== null && $result['completed']['completionRecordId'] !== null) {
            $record = LearningCompletionRecord::query()->where('user_id', $user->id)->whereKey($result['completed']['completionRecordId'])->first();
            if ($record !== null) {
                $certificate = collect($this->credentials->forRecord($record))->firstWhere('status', 'valid');
                if ($certificate !== null) {
                    $result['completed']['certificateUrl'] = '/portal/learning/records/'.$record->id.'/certificate/'.$certificate['id'];
                    $result['completed']['certificateBytes'] = $certificate['bytes'];
                }
            }
        }

        return $result;
    }

    /**
     * The release snapshot includes every reviewed curriculum node, so a
     * course-only offering must explicitly project just its own subtree.
     *
     * @return array{LearningGrant,LearningOffering,CurriculumRelease,list<array<string,mixed>>,string}|null
     */
    private function scope(User $user, int $grantId, ?string $locale): ?array
    {
        $grant = $this->access->active($user, $grantId);
        if ($grant === null) {
            return null;
        }
        $offering = LearningOffering::query()->where('organization_id', $grant->organization_id)->whereKey($grant->offering_id)->where('release_id', $grant->release_id)->first();
        $release = CurriculumRelease::query()->where('organization_id', $grant->organization_id)->whereKey($grant->release_id)->first();
        if ($offering === null || $release === null) {
            return null;
        }
        $locale = $locale === null ? $offering->locale : strtolower($locale);
        if (! in_array($locale, $release->locales, true)) {
            return null;
        }
        $found = [];
        $tree = [];
        foreach ($release->snapshot as $entry) {
            if ($entry['id'] === $offering->course_node_id || ($entry['parent_id'] !== null && isset($found[$entry['parent_id']]))) {
                $found[$entry['id']] = true;
                $tree[] = $entry;
            }
        }
        if ($tree === []) {
            return null;
        }

        return [$grant, $offering, $release, $tree, $locale];
    }

    public function permitsLesson(User $user, int $grantId, int $lessonId, string $locale): bool
    {
        $scope = $this->scope($user, $grantId, $locale);

        if ($scope === null) {
            return false;
        }
        $node = collect($scope[3])->first(fn ($node) => $node['id'] === $lessonId && $node['kind'] === 'lesson');

        return $node !== null && $this->canOpen($scope[0], $node);
    }

    /**
     * @param  list<array<string,mixed>>  $nodes
     * @param  list<int>  $completed
     * @return array<string,mixed>|null
     */
    private function nextLesson(array $nodes, array $completed): ?array
    {
        $available = array_values(array_filter($nodes, fn ($node) => $node['kind'] === 'lesson' && ! in_array($node['id'], $completed, true) && LessonAccessPolicy::unlocked($node, $completed)));
        foreach ($available as $node) {
            if (LessonAccessPolicy::required($node)) {
                return $node;
            }
        }

        return $available[0] ?? null;
    }

    /** @param array<string,mixed> $node */
    private function canOpen(LearningGrant $grant, array $node): bool
    {
        $prerequisites = LessonAccessPolicy::prerequisites($node);
        if ($prerequisites === []) {
            return true;
        }

        return DB::table('learning_progress')->where('organization_id', $grant->organization_id)->where('grant_id', $grant->id)->whereIn('node_id', $prerequisites)->count() === count($prerequisites);
    }

    public function course(User $user, int $grantId, ?int $nodeId, ?string $locale): ?array
    {
        $scope = $this->scope($user, $grantId, $locale);
        if ($scope === null) {
            return null;
        }
        [$grant,$offering,$release,$nodes,$locale] = $scope;
        $completed = array_values(DB::table('learning_progress')->where('organization_id', $grant->organization_id)->where('grant_id', $grant->id)->pluck('node_id')->map(fn ($id) => (int) $id)->all());
        $lessons = array_values(array_filter($nodes, fn ($node) => $node['kind'] === 'lesson'));
        if ($nodeId === null) {
            $nodeId = $this->nextLesson($nodes, $completed)['id'] ?? $lessons[0]['id'] ?? $offering->course_node_id;
        }
        $selected = collect($nodes)->firstWhere('id', $nodeId);
        if ($selected === null || ! LessonAccessPolicy::unlocked($selected, $completed)) {
            return null;
        }
        $version = $selected['translations'][$locale];
        $content = $version['content'] ?? [];
        $assessments = LearningAssessmentVersion::query()->where('organization_id', $grant->organization_id)->where('release_id', $release->id)->where('lesson_node_id', $nodeId)->orderBy('id')->limit(20)->get()->map(fn (LearningAssessmentVersion $assessment) => ['id' => $assessment->id, 'title' => $assessment->definition['titles'][$locale], 'kind' => $assessment->definition['kind']])->all();
        $resources = [];
        $native = $content['native_resources'] ?? [];
        $assets = $native === [] ? [] : $this->media->find($grant->organization_id, array_column($native, 'asset_id'));
        foreach ($native as $index => $row) {
            $asset = $assets[$row['asset_id']] ?? null;
            $kind = $asset !== null && $asset->scanStatus === 'clean' && $asset->publicUrl === null ? PlayableMedia::kind($asset->mediaType) : null;
            $url = '/portal/learning/'.$grantId.'/lessons/'.$nodeId.'/resources/'.$index;
            $tracks = [];
            if ($kind === 'video') {
                foreach ($row['captions'] ?? [] as $track => $caption) {
                    $tracks[] = ['locale' => $caption['locale'], 'url' => $url.'/captions/'.$track.'?locale='.rawurlencode($locale)];
                }
            }
            $resources[] = ['title' => $row['title'], 'caption' => $row['caption'] ?? null, 'transcript' => $row['transcript'] ?? null, 'index' => $index, 'downloadUrl' => $url.'?locale='.rawurlencode($locale), 'playback' => $kind === null ? null : ['kind' => $kind, 'url' => $url.'/play?locale='.rawurlencode($locale), 'mime' => $asset->mediaType], 'bytes' => $asset?->bytes, 'tracks' => $tracks];
        }
        $tree = [];
        foreach ($nodes as $node) {
            $tree[] = ['id' => $node['id'], 'parentId' => $node['id'] === $offering->course_node_id ? null : $node['parent_id'], 'kind' => $node['kind'], 'title' => $node['translations'][$locale]['title'], 'completed' => in_array($node['id'], $completed, true), 'locked' => ! LessonAccessPolicy::unlocked($node, $completed), 'prerequisites' => LessonAccessPolicy::prerequisites($node), 'required' => $node['kind'] !== 'lesson' || LessonAccessPolicy::required($node), 'durationMinutes' => $node['kind'] === 'lesson' ? TeachingContent::duration($node['translations'][$locale]['content'] ?? []) : null];
        }

        $path = $nodeId === $offering->course_node_id && $selected['kind'] === 'course' ? ['startsAt' => $grant->starts_at->toIso8601String(), 'endsAt' => $grant->ends_at?->toIso8601String(), 'nextLessonId' => $this->nextLesson($nodes, $completed)['id'] ?? null, 'nextSession' => $this->agenda->nextForGrant($grant, $locale)] : null;

        return ['id' => $grantId, 'path' => $path, 'title' => $nodes[0]['translations'][$locale]['title'], 'coverUrl' => isset($nodes[0]['translations'][$locale]['content']['cover']) ? '/portal/learning/'.$grantId.'/cover?locale='.rawurlencode($locale) : null, 'locale' => $locale, 'locales' => $release->locales, 'tree' => $tree, 'completed' => count(array_filter($lessons, fn ($lesson) => in_array($lesson['id'], $completed, true))), 'total' => count($lessons), 'completion' => $this->completion->evaluate($grant, $completed),
            'selected' => ['id' => $nodeId, 'kind' => $selected['kind'], 'title' => $version['title'], 'notes' => $version['notes'], 'format' => $content['format'] ?? 'plain', 'outcomes' => $content['outcomes'] ?? [], 'assessments' => $assessments, 'resources' => $content['resources'] ?? [], 'nativeResources' => $resources, 'personalNote' => $selected['kind'] === 'lesson' ? $this->notes->read($grant, $nodeId) : null, 'completed' => in_array($nodeId, $completed, true)]];
    }

    public function transcript(User $user, int $grantId, int $page): ?array
    {
        return $this->transcripts->own($user, $grantId, $page);
    }

    public function record(User $user, int $recordId): ?array
    {
        if (! $user->hasVerifiedEmail()) {
            return null;
        }
        $record = LearningCompletionRecord::query()->where('user_id', $user->id)->whereKey($recordId)->first();

        return $record === null ? null : ['id' => $record->id, 'grantId' => $record->grant_id, 'reference' => $record->reference, 'issuer' => $record->issuer_name, 'learner' => $record->learner_name, 'course' => $record->course_title, 'locale' => $record->locale, 'recordedAt' => $record->recorded_at->toIso8601String(), 'evidence' => $record->evidence, 'reviewNeeded' => $this->completion->reviewNeeded($record), 'credentials' => $this->credentials->forRecord($record)];
    }

    public function cover(User $user, int $grantId, ?string $locale = null): ?Response
    {
        return $this->covers->learner($user, $grantId, $locale);
    }

    public function certificate(User $user, int $recordId, int $credentialId, bool $preview = false): ?Response
    {
        if (! $user->hasVerifiedEmail()) {
            return null;
        }
        $record = LearningCompletionRecord::query()->where('user_id', $user->id)->whereKey($recordId)->first();

        return $record === null ? null : $this->credentials->download($record, $credentialId, $preview);
    }

    public function complete(User $user, int $grantId, int $nodeId, ?string $locale): bool
    {
        return DB::transaction(function () use ($user, $grantId, $nodeId, $locale): bool {
            $locked = LearningGrant::query()->where('user_id', $user->id)->whereKey($grantId)->lockForUpdate()->first();
            if ($locked === null) {
                return false;
            }
            $scope = $this->scope($user, $grantId, $locale);
            if ($scope === null) {
                return false;
            }
            [$grant,,, $nodes] = $scope;
            $node = collect($nodes)->firstWhere('id', $nodeId);
            if ($node === null || $node['kind'] !== 'lesson' || ! $this->canOpen($grant, $node)) {
                return false;
            }
            DB::table('learning_progress')->insertOrIgnore(['organization_id' => $grant->organization_id, 'grant_id' => $grant->id, 'node_id' => $nodeId, 'completed_at' => now()]);

            return true;
        });
    }

    public function download(User $user, int $grantId, int $nodeId, string $locale, int $resource): ?Response
    {
        $scope = $this->scope($user, $grantId, $locale);
        if ($scope === null) {
            return null;
        }
        [$grant,,, $nodes,$locale] = $scope;
        $node = collect($nodes)->firstWhere('id', $nodeId);
        if ($node === null || ! $this->canOpen($grant, $node)) {
            return null;
        }
        $row = $node['translations'][$locale]['content']['native_resources'][$resource] ?? null;
        if ($row === null) {
            return null;
        }
        $id = (int) $row['asset_id'];
        $asset = $this->media->find($grant->organization_id, [$id])[$id] ?? null;
        if ($asset === null || $asset->scanStatus !== 'clean' || $asset->publicUrl !== null) {
            return null;
        }
        $response = $this->media->download($grant->organization_id, $id);
        if (! $response instanceof StreamedResponse) {
            return null;
        }
        $stream = $response->getCallback();
        $response->setCallback(function () use ($user, $grantId, $grant, $id, $stream): void {
            $current = $this->access->active($user, $grantId);
            $asset = $this->media->find($grant->organization_id, [$id])[$id] ?? null;
            if ($current !== null && $current->release_id === $grant->release_id && $asset !== null && $asset->scanStatus === 'clean' && $asset->publicUrl === null && $stream !== null) {
                $stream();
            }
        });

        return $response;
    }

    public function saveNote(User $user, int $grantId, int $nodeId, string $body, int $revision): ?array
    {
        return DB::transaction(function () use ($user, $grantId, $nodeId, $body, $revision): ?array {
            $locked = LearningGrant::query()->where('user_id', $user->id)->whereKey($grantId)->lockForUpdate()->first();
            if ($locked === null) {
                return null;
            }
            $scope = $this->scope($user, $grantId, null);
            if ($scope === null) {
                return null;
            }
            [$grant,,, $nodes] = $scope;
            $node = collect($nodes)->firstWhere('id', $nodeId);
            if ($node === null || $node['kind'] !== 'lesson' || ! $this->canOpen($grant, $node)) {
                return null;
            }

            return $this->notes->save($grant, $nodeId, $body, $revision);
        });
    }

    public function captions(User $user, int $grantId, int $nodeId, string $locale, int $resource, int $track): ?Response
    {
        $scope = $this->scope($user, $grantId, $locale);
        if ($scope === null) {
            return null;
        }
        [$grant,,, $nodes, $locale] = $scope;
        $node = collect($nodes)->firstWhere('id', $nodeId);
        if ($node === null || ! $this->canOpen($grant, $node)) {
            return null;
        }
        $row = $node['translations'][$locale]['content']['native_resources'][$resource] ?? null;
        $caption = $row['captions'][$track] ?? null;
        if ($row === null || $caption === null) {
            return null;
        }
        $id = (int) $row['asset_id'];
        $asset = $this->media->find($grant->organization_id, [$id])[$id] ?? null;
        if ($asset === null || $asset->scanStatus !== 'clean' || $asset->publicUrl !== null || PlayableMedia::kind($asset->mediaType) !== 'video') {
            return null;
        }

        return response($caption['vtt'], 200, ['Content-Type' => 'text/vtt; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function playback(User $user, int $grantId, int $nodeId, string $locale, int $resource, ?string $range): ?Response
    {
        $scope = $this->scope($user, $grantId, $locale);
        if ($scope === null) {
            return null;
        }
        [$grant,,, $nodes, $locale] = $scope;
        $node = collect($nodes)->firstWhere('id', $nodeId);
        if ($node === null || ! $this->canOpen($grant, $node)) {
            return null;
        }
        $row = $node['translations'][$locale]['content']['native_resources'][$resource] ?? null;
        if ($row === null) {
            return null;
        }
        $id = (int) $row['asset_id'];
        $asset = $this->media->find($grant->organization_id, [$id])[$id] ?? null;
        if ($asset === null || $asset->scanStatus !== 'clean' || $asset->publicUrl !== null || PlayableMedia::kind($asset->mediaType) === null) {
            return null;
        }
        $response = $this->media->playback($grant->organization_id, $id, $range);
        if ($response instanceof StreamedResponse) {
            $stream = $response->getCallback();
            $response->setCallback(function () use ($user, $grantId, $grant, $id, $stream): void {
                $current = $this->access->active($user, $grantId);
                $asset = $this->media->find($grant->organization_id, [$id])[$id] ?? null;
                if ($current !== null && $current->release_id === $grant->release_id && $asset !== null && $asset->scanStatus === 'clean' && $asset->publicUrl === null && PlayableMedia::kind($asset->mediaType) !== null && $stream !== null) {
                    $stream();
                }
            });
        }

        return $response;
    }
}
