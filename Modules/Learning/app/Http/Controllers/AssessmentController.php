<?php

namespace Modules\Learning\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Learning\Actions\CorrectLearningGrade;
use Modules\Learning\Actions\MarkLearningAttempt;
use Modules\Learning\Actions\PublishLearningAssessment;
use Modules\Learning\Actions\ReleaseLearningGrade;
use Modules\Learning\Actions\SaveLearningAssessment;
use Modules\Learning\Services\AssessmentWorkspace;
use Modules\Learning\Services\AttemptEvidence;
use Modules\Learning\Services\FacilitatorAuthority;
use Modules\Learning\Services\PublishedQuestionBank;
use Symfony\Component\HttpFoundation\Response;

final readonly class AssessmentController
{
    public function __construct(private AccessControl $access) {}

    public function index(Request $request, Organization $organization, AssessmentWorkspace $workspace): Response
    {
        $this->actor($request, $organization);
        $valid = $request->validate(['root' => ['nullable', 'integer', 'min:1'], 'lesson' => ['nullable', 'integer', 'min:1'], 'assessment' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $props = $workspace->author($organization, isset($valid['root']) ? (int) $valid['root'] : null, isset($valid['lesson']) ? (int) $valid['lesson'] : null, isset($valid['assessment']) ? (int) $valid['assessment'] : null, (int) ($valid['page'] ?? 1));

        return $this->page($request, $organization, 'learning/assessments', $props);
    }

    public function bank(Request $request, Organization $organization, PublishedQuestionBank $bank): Response
    {
        $this->actor($request, $organization);
        $valid = $request->validate(['version' => ['nullable', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return response()->json($bank->browse($organization, isset($valid['version']) ? (int) $valid['version'] : null, $valid['search'] ?? '', (int) ($valid['page'] ?? 1)))->header('Cache-Control', 'private, no-store');
    }

    public function marking(Request $request, Organization $organization, AssessmentWorkspace $workspace, FacilitatorAuthority $facilitator): Response
    {
        $actor = $this->markingActor($request, $organization, $facilitator);
        $manager = $facilitator->manages($organization, $actor);
        $valid = $request->validate(['attempt' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1', 'max:100'], 'search' => ['nullable', 'string', 'max:120'], 'status' => ['nullable', 'in:pending,unreleased,released'], 'locale' => ['nullable', 'string', 'max:16'], 'kind' => ['nullable', 'in:diagnostic,formative,summative'], 'offering' => ['nullable', 'integer', 'min:1']]);
        $filters = ['search' => trim($valid['search'] ?? ''), 'status' => $valid['status'] ?? '', 'locale' => $valid['locale'] ?? '', 'kind' => $valid['kind'] ?? '', 'offering' => isset($valid['offering']) ? (int) $valid['offering'] : null];

        return $this->page($request, $organization, 'learning/marking', $workspace->marking($organization, isset($valid['attempt']) ? (int) $valid['attempt'] : null, (int) ($valid['page'] ?? 1), $manager ? null : $actor, $filters) + ['canRelease' => $manager]);
    }

    public function save(Request $request, Organization $organization, SaveLearningAssessment $save): Response
    {
        $actor = $this->actor($request, $organization);
        try {
            $valid = Validator::make($request->only('release', 'lesson', 'assessment', 'revision', 'definition'), ['release' => ['required', 'integer', 'min:1'], 'lesson' => ['required', 'integer', 'min:1'], 'assessment' => ['nullable', 'integer', 'min:1'], 'revision' => ['required', 'integer', 'min:0'], 'definition' => ['required', 'array']])->validate();
            $row = $save->handle($organization, $actor, (int) $valid['release'], (int) $valid['lesson'], isset($valid['assessment']) ? (int) $valid['assessment'] : null, (int) $valid['revision'], $valid['definition']);
        } catch (ValidationException $e) {
            return $this->errors($request, $e);
        }

        return to_route('learning.assessments.index', ['organization' => $organization->slug, 'assessment' => $row->id]);
    }

    public function publish(Request $request, Organization $organization, string $assessment, PublishLearningAssessment $publish): RedirectResponse
    {
        $actor = $this->actor($request, $organization);
        $valid = $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        $publish->handle($organization, $actor, (int) $assessment, (int) $valid['revision']);

        return to_route('learning.assessments.index', ['organization' => $organization->slug, 'assessment' => $assessment]);
    }

    public function mark(Request $request, Organization $organization, string $attempt, MarkLearningAttempt $mark, FacilitatorAuthority $facilitator): Response
    {
        $actor = $this->markingActor($request, $organization, $facilitator);
        abort_unless($facilitator->canMark($organization, $actor, (int) $attempt), 404);
        try {
            $valid = Validator::make($request->only('marks', 'feedback'), ['marks' => ['required', 'array', 'max:100'], 'feedback' => ['nullable', 'string', 'max:16000']])->validate();
            $mark->handle($organization, $actor, (int) $attempt, $valid['marks'], $valid['feedback'] ?? '');
        } catch (ValidationException $e) {
            return $this->errors($request, $e);
        }

        return to_route('learning.marking.index', ['organization' => $organization->slug, 'attempt' => $attempt]);
    }

    public function release(Request $request, Organization $organization, string $attempt, ReleaseLearningGrade $release): RedirectResponse
    {
        $release->handle($organization, $this->actor($request, $organization), (int) $attempt);

        return to_route('learning.marking.index', ['organization' => $organization->slug, 'attempt' => $attempt]);
    }

    public function correct(Request $request, Organization $organization, string $attempt, CorrectLearningGrade $correct): Response
    {
        $actor = $this->actor($request, $organization);
        try {
            $valid = Validator::make($request->only('marks', 'feedback', 'reason', 'revision'), ['marks' => ['present', 'array', 'max:100'], 'feedback' => ['nullable', 'string', 'max:16000'], 'reason' => ['required', 'string', 'max:1000'], 'revision' => ['required', 'integer', 'min:0', 'max:99']])->validate();
            $correct->handle($organization, $actor, (int) $attempt, (int) $valid['revision'], $valid['marks'], $valid['feedback'] ?? '', $valid['reason']);
        } catch (ValidationException $e) {
            return $this->errors($request, $e);
        }

        return to_route('learning.marking.index', ['organization' => $organization->slug, 'attempt' => $attempt]);
    }

    public function downloadEvidence(Request $request, Organization $organization, string $attempt, string $key, AttemptEvidence $evidence, FacilitatorAuthority $facilitator): Response
    {
        $actor = $this->markingActor($request, $organization, $facilitator);
        abort_unless($facilitator->canMark($organization, $actor, (int) $attempt), 404);
        $response = $evidence->staffDownload($organization, (int) $attempt, $key);
        abort_if($response === null, 404);

        return $response;
    }

    private function errors(Request $request, ValidationException $e): Response
    {
        return $request->expectsJson() ? response()->json(['errors' => $e->errors()], 422) : back()->withErrors($e->errors());
    }

    /** @param array<string,mixed> $props */
    private function page(Request $request, Organization $organization, string $page, array $props): Response
    {
        $response = Inertia::render($page, ['organization' => ['id' => $organization->id, 'name' => $organization->name, 'slug' => $organization->slug]] + $props)->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function markingActor(Request $request, Organization $organization, FacilitatorAuthority $facilitator): Membership
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $actor = $this->access->activeMembership($user, $organization);
        abort_if($actor === null || (! $facilitator->manages($organization, $actor) && ! $facilitator->assigned($actor)), 403);

        return $actor;
    }

    private function actor(Request $request, Organization $organization): Membership
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->access->hasPermission($user, $organization, 'learning.manage'), 403);
        $actor = $this->access->activeMembership($user, $organization);
        abort_if($actor === null, 403);

        return $actor;
    }
}
