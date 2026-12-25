<?php

namespace Modules\Learning\Services;

use App\Contracts\Calendar\CalendarWindow;
use App\Contracts\Learning\ClientLearning;
use App\Contracts\Media\MediaAssets;
use App\Models\User;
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
    public function __construct(private LearnerAccess $access, private MediaAssets $media, private CompletionEvidence $completion, private CredentialDirectory $credentials, private LearningTranscript $transcripts, private LearningAgenda $agenda, private CourseCovers $covers) {}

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

    public function page(User $user, int $page): array
    {
        if (! $user->hasVerifiedEmail()) {
            return ['rows' => [], 'total' => 0, 'page' => 1, 'lastPage' => 1];
        }
        $list = DB::table('learning_registrations as r')->join('learning_offerings as o', fn ($join) => $join->on('r.organization_id', 'o.organization_id')->on('r.offering_id', 'o.id'))
            ->leftJoin('learning_grants as g', fn ($join) => $join->on('r.organization_id', 'g.organization_id')->on('r.id', 'g.registration_id')->on('r.user_id', 'g.user_id'))
            ->leftJoin('learning_paid_policies as pp', fn ($join) => $join->on('r.organization_id', 'pp.organization_id')->on('r.offering_id', 'pp.offering_id'))
            ->leftJoin('learning_completion_records as cr', fn ($join) => $join->on('g.organization_id', 'cr.organization_id')->on('g.id', 'cr.grant_id')->on('g.user_id', 'cr.user_id'))
            ->leftJoin('learning_release_covers as cv', fn ($join) => $join->on('o.organization_id', 'cv.organization_id')->on('o.release_id', 'cv.release_id')->on('o.course_node_id', 'cv.node_id')->on('o.locale', 'cv.locale'))
            ->where('r.user_id', $user->id)->select(['r.id', 'r.state as registration_state', 'o.title', 'o.locale', 'o.mode', 'o.public_key', 'o.lesson_count', 'o.course_node_id', 'g.id as grant_id', 'g.state as grant_state', 'g.starts_at', 'g.ends_at', 'cr.id as completion_record_id', 'pp.id as paid_policy_id', 'cv.asset_id as cover_asset_id'])
            ->selectSub(DB::table('learning_progress as p')->selectRaw('COUNT(*)')->whereColumn('p.organization_id', 'g.organization_id')->whereColumn('p.grant_id', 'g.id'), 'completed_count')
            ->orderByDesc('r.id')->paginate(12, ['*'], 'page', $page);
        $now = now();
        $rows = [];
        foreach ($list->items() as $row) {
            $state = $row->grant_state === null ? $row->registration_state : ($row->grant_state !== 'active' ? $row->grant_state : ($row->ends_at !== null && $now->greaterThanOrEqualTo($row->ends_at) ? 'expired' : ($now->lessThan($row->starts_at) ? 'not_started' : 'active')));
            $rows[] = ['id' => (int) $row->id, 'title' => $row->title, 'locale' => $row->locale, 'mode' => $row->mode, 'registrationState' => $row->registration_state, 'state' => $state === 'active' && $row->paid_policy_id !== null ? 'payment_check' : $state, 'grantId' => $state === 'active' ? (int) $row->grant_id : null, 'coverUrl' => $state === 'active' && $row->cover_asset_id !== null ? '/portal/learning/'.$row->grant_id.'/cover' : null, 'transcriptGrantId' => $row->grant_id === null ? null : (int) $row->grant_id, 'registrationKey' => $row->public_key, 'courseNodeId' => (int) $row->course_node_id, 'lessonCount' => $row->lesson_count === null ? null : (int) $row->lesson_count, 'completedLessons' => $row->grant_id === null ? null : (int) $row->completed_count, 'startsAt' => $row->starts_at, 'endsAt' => $row->ends_at, 'completionRecordId' => $row->completion_record_id === null ? null : (int) $row->completion_record_id];
        }

        return ['rows' => $rows, 'total' => $list->total(), 'page' => $list->currentPage(), 'lastPage' => $list->lastPage()];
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

        return $scope !== null && collect($scope[3])->first(fn ($node) => $node['id'] === $lessonId && $node['kind'] === 'lesson') !== null;
    }

    public function course(User $user, int $grantId, ?int $nodeId, ?string $locale): ?array
    {
        $scope = $this->scope($user, $grantId, $locale);
        if ($scope === null) {
            return null;
        }
        [$grant,$offering,$release,$nodes,$locale] = $scope;
        $completed = DB::table('learning_progress')->where('organization_id', $grant->organization_id)->where('grant_id', $grant->id)->pluck('node_id')->map(fn ($id) => (int) $id)->all();
        $lessons = array_values(array_filter($nodes, fn ($node) => $node['kind'] === 'lesson'));
        if ($nodeId === null) {
            foreach ($lessons as $lesson) {
                if (! in_array($lesson['id'], $completed, true)) {
                    $nodeId = $lesson['id'];
                    break;
                }
            }
            $nodeId ??= $lessons[0]['id'] ?? $offering->course_node_id;
        }
        $selected = collect($nodes)->firstWhere('id', $nodeId);
        if ($selected === null) {
            return null;
        }
        $version = $selected['translations'][$locale];
        $content = $version['content'] ?? [];
        $assessments = LearningAssessmentVersion::query()->where('organization_id', $grant->organization_id)->where('release_id', $release->id)->where('lesson_node_id', $nodeId)->orderBy('id')->limit(20)->get()->map(fn (LearningAssessmentVersion $assessment) => ['id' => $assessment->id, 'title' => $assessment->definition['titles'][$locale], 'kind' => $assessment->definition['kind']])->all();
        $resources = [];
        foreach ($content['native_resources'] ?? [] as $index => $row) {
            $resources[] = ['title' => $row['title'], 'caption' => $row['caption'] ?? null, 'transcript' => $row['transcript'] ?? null, 'index' => $index, 'downloadUrl' => '/portal/learning/'.$grantId.'/lessons/'.$nodeId.'/resources/'.$index.'?locale='.rawurlencode($locale)];
        }
        $tree = [];
        foreach ($nodes as $node) {
            $tree[] = ['id' => $node['id'], 'parentId' => $node['id'] === $offering->course_node_id ? null : $node['parent_id'], 'kind' => $node['kind'], 'title' => $node['translations'][$locale]['title'], 'completed' => in_array($node['id'], $completed, true)];
        }

        return ['id' => $grantId, 'title' => $nodes[0]['translations'][$locale]['title'], 'coverUrl' => isset($nodes[0]['translations'][$locale]['content']['cover']) ? '/portal/learning/'.$grantId.'/cover?locale='.rawurlencode($locale) : null, 'locale' => $locale, 'locales' => $release->locales, 'tree' => $tree, 'completed' => count(array_filter($lessons, fn ($lesson) => in_array($lesson['id'], $completed, true))), 'total' => count($lessons), 'completion' => $this->completion->evaluate($grant, array_values($completed)),
            'selected' => ['id' => $nodeId, 'kind' => $selected['kind'], 'title' => $version['title'], 'notes' => $version['notes'], 'format' => $content['format'] ?? 'plain', 'outcomes' => $content['outcomes'] ?? [], 'assessments' => $assessments, 'resources' => $content['resources'] ?? [], 'nativeResources' => $resources, 'completed' => in_array($nodeId, $completed, true)]];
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

        return $record === null ? null : ['id' => $record->id, 'reference' => $record->reference, 'issuer' => $record->issuer_name, 'learner' => $record->learner_name, 'course' => $record->course_title, 'locale' => $record->locale, 'recordedAt' => $record->recorded_at->toIso8601String(), 'evidence' => $record->evidence, 'reviewNeeded' => $this->completion->reviewNeeded($record), 'credentials' => $this->credentials->forRecord($record)];
    }

    public function cover(User $user, int $grantId, ?string $locale = null): ?Response
    {
        return $this->covers->learner($user, $grantId, $locale);
    }

    public function certificate(User $user, int $recordId, int $credentialId): ?Response
    {
        if (! $user->hasVerifiedEmail()) {
            return null;
        }
        $record = LearningCompletionRecord::query()->where('user_id', $user->id)->whereKey($recordId)->first();

        return $record === null ? null : $this->credentials->download($record, $credentialId);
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
            if ($node === null || $node['kind'] !== 'lesson') {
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
}
