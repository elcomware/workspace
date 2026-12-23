<?php

namespace Modules\Performance\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Performance\Actions\ConfirmQuestionnaireRoster;
use Modules\Performance\Actions\CreateQuestionnaireCycle;
use Modules\Performance\Actions\LaunchReviewQuestionnaire;
use Modules\Performance\Actions\SubmitReviewQuestionnaire;
use Modules\Performance\Models\ReviewTemplateVersion;
use Modules\Performance\Services\QuestionnairePublishedResult;
use Modules\Performance\Services\QuestionnaireRosterPreview;
use Modules\Performance\Services\QuestionnaireWorkbench;
use Modules\Performance\Services\ReviewRoster;
use Modules\Performance\Support\ReviewTemplateAuthorizer;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class QuestionnaireWorkbenchController
{
    public function __construct(private readonly ReviewTemplateAuthorizer $authorizer, private readonly QuestionnaireWorkbench $workbench) {}

    public function manage(Request $request, Organization $organization, QuestionnaireRosterPreview $service, ReviewRoster $rosters): Response
    {
        $actor = $this->authorizer->manager($organization, $this->actor($request));
        $preview = null;
        if ($request->has('version_id')) {
            $x = $this->scope($request);
            $preview = $service->handle($organization, $actor, (int) $x['version_id'], $x['date'], $x['scope'], isset($x['subject_id']) ? (int) $x['subject_id'] : null, (bool) ($x['descendants'] ?? false), $x['mode']);
            unset($preview['accounts']);
            $preview['previous'] = DB::table('review_roster_proposals')->where('organization_id', $organization->id)->where('confirmed_by', $actor->id)->where('preview_hash', $preview['fingerprint'])->max('id');
            $preview['input'] = $x;
        }

        $choice = $request->validate(['proposal' => ['nullable', 'integer', 'min:1'], 'cycle' => ['nullable', 'integer', 'min:1'], 'after' => ['nullable', 'integer', 'min:1']]);
        $confirmed = null;
        if (isset($choice['proposal'])) {
            $confirmed = DB::table('review_questionnaire_roster_snapshots as s')
                ->join('review_roster_proposals as r', fn ($j) => $j->on('r.organization_id', 's.organization_id')->on('r.id', 's.proposal_id'))
                ->where('r.organization_id', $organization->id)->where('r.confirmed_by', $actor->id)
                ->where('r.id', (int) $choice['proposal'])->first(['s.proposal_id', 's.template_version_id']);
            abort_if($confirmed === null, 404);
        }
        $versions = ReviewTemplateVersion::query()->where('organization_id', $organization->id)->latest('id')->limit(50)->get()
            ->map(static fn (ReviewTemplateVersion $v): array => ['id' => $v->id, 'name' => $v->definition['name'], 'version' => $v->version]);
        $cycles = DB::table('review_cycles')->where('organization_id', $organization->id)->where('workflow', 'questionnaire')->latest('id')->limit(50)
            ->get(['id', 'name', 'starts', 'ends', 'status']);
        $options = ($rosters->preview($organization->id, now()->toDateString(), 'organization')['options'] ?? []);
        $options = array_map(static fn (array $rows): array => array_slice($rows, 0, 500), $options);

        return $this->page($request, 'performance/questionnaire-manage', $organization, compact('preview', 'confirmed', 'versions', 'cycles', 'options') + [
            'today' => now()->toDateString(),
            'selectedCycle' => isset($choice['cycle']) ? (int) $choice['cycle'] : null,
            'summary' => isset($choice['cycle']) ? $this->workbench->summary($organization, $actor, (int) $choice['cycle'], isset($choice['after']) ? (int) $choice['after'] : null) : null,
        ]);
    }

    public function createCycle(Request $request, Organization $organization, CreateQuestionnaireCycle $action): RedirectResponse
    {
        $actor = $this->authorizer->manager($organization, $this->actor($request));
        abort_if(strlen($request->getContent()) > 4096, 413);
        $cycle = $action->handle($organization, $actor, $request->only(['name', 'starts', 'ends']));

        return to_route('performance.questionnaires.manage', ['organization' => $organization->slug, 'cycle' => $cycle->id]);
    }

    public function confirm(Request $request, Organization $organization, ConfirmQuestionnaireRoster $action): RedirectResponse
    {
        $actor = $this->authorizer->manager($organization, $this->actor($request));
        abort_if(strlen($request->getContent()) > 400000, 413);
        $x = $this->scope($request) + $request->validate([
            'fingerprint' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'previous' => ['nullable', 'integer', 'min:1'],
            'selections' => ['required', 'array', 'max:501'],
            'selections.*' => ['array:self_id,manager_id,peer_id,override_reason'],
            'selections.*.self_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'selections.*.manager_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'selections.*.peer_id' => ['sometimes', 'required', 'integer', 'min:1'],
            'selections.*.override_reason' => ['nullable', 'string', 'max:500'],
        ]);
        $selections = [];
        foreach ($x['selections'] as $subject => $selection) {
            $selections[$subject] = [];
            foreach ($selection as $key => $value) {
                $selections[$subject][$key] = $key === 'override_reason' ? ($value ?? '') : (int) $value;
            }
        }
        $proposal = $action->handle($organization, $actor, (int) $x['version_id'], $x['date'], $x['scope'], isset($x['subject_id']) ? (int) $x['subject_id'] : null, (bool) ($x['descendants'] ?? false), $x['mode'], $x['fingerprint'], isset($x['previous']) ? (int) $x['previous'] : null, $selections);

        return to_route('performance.questionnaires.manage', ['organization' => $organization->slug, 'proposal' => $proposal]);
    }

    public function launch(Request $request, Organization $organization, LaunchReviewQuestionnaire $action): RedirectResponse
    {
        $actor = $this->authorizer->manager($organization, $this->actor($request));
        abort_if(strlen($request->getContent()) > 4096, 413);
        $x = $request->validate(['cycle_id' => ['required', 'integer', 'min:1'], 'proposal' => ['required', 'integer', 'min:1'], 'version_id' => ['required', 'integer', 'min:1']]);
        abort_unless(DB::table('review_questionnaire_roster_snapshots')->where('organization_id', $organization->id)->where('proposal_id', (int) $x['proposal'])->exists(), 404);
        $action->handle($organization, $actor, (int) $x['cycle_id'], (int) $x['proposal'], (int) $x['version_id']);

        return to_route('performance.questionnaires.manage', ['organization' => $organization->slug, 'cycle' => $x['cycle_id']]);
    }

    public function assignments(Request $request, Organization $organization): Response
    {
        $x = $request->validate(['after' => ['nullable', 'string', 'max:1024']]);

        $inbox = $this->workbench->assignments($organization, $this->actor($request), $x['after'] ?? null);

        return $this->page($request, 'performance/questionnaire-review', $organization, ['inbox' => $inbox, 'assignment' => null, 'subjects' => $this->subjects($organization, array_column($inbox['items'], 'subject_key'))]);
    }

    public function assignment(Request $request, Organization $organization, string $assignment, QuestionnairePublishedResult $results): Response
    {
        $actor = $this->actor($request);
        $detail = $this->workbench->detail($organization, $actor, (int) $assignment);
        $resultTarget = null;
        $target = DB::table('review_questionnaire_assignments')->where('organization_id', $organization->id)->where('id', (int) $assignment)->where('reviewer_membership_id', $actor->id)->value('target_id');
        if ($target !== null) {
            try {
                $results->show($organization, $actor, (int) $target);
                $resultTarget = (int) $target;
            } catch (ModelNotFoundException|NotFoundHttpException) {
                // No released result visible to this account.
            }
        }
        $today = now()->toDateString();
        $detail['can_submit'] = DB::table('review_cycles')->where('organization_id', $organization->id)->where('id', $detail['cycle_id'])
            ->where('workflow', 'questionnaire')->where('status', 'open')->whereDate('starts', '<=', $today)->whereDate('ends', '>=', $today)->exists();

        return $this->page($request, 'performance/questionnaire-review', $organization, ['inbox' => null, 'assignment' => $detail, 'resultTarget' => $resultTarget, 'subjects' => $this->subjects($organization, [$detail['subject_key']])]);
    }

    public function submit(Request $request, Organization $organization, string $assignment, SubmitReviewQuestionnaire $action): RedirectResponse
    {
        $destination = ['organization' => $organization->slug, 'assignment' => $assignment];
        try {
            $actor = $this->actor($request);
            $this->workbench->detail($organization, $actor, (int) $assignment);
            abort_if(strlen($request->getContent()) > 1100000, 413);
            $x = $request->validate(['answers' => ['present', 'array', 'list', 'max:1500']]);
            $action->handle($organization, $actor, (int) $assignment, $x['answers']);
        } catch (ValidationException $error) {
            if ($request->expectsJson()) {
                throw $error;
            }

            // The default form redirect flashes even invalid rich text into the session.
            $request->session()->forget('_old_input');

            return to_route('performance.questionnaires.assignment', $destination)->withErrors($error->errors(), $error->errorBag);
        } finally {
            // Keep parsed response data out of downstream exception/middleware context.
            $request->replace([]);
            $request->query->replace([]);
        }

        return to_route('performance.questionnaires.assignment', $destination);
    }

    /** @param list<string> $keys
     * @return array<string,string>
     */
    private function subjects(Organization $organization, array $keys): array
    {
        $names = in_array('organization', $keys, true) ? ['organization' => $organization->name] : [];
        foreach (['employee' => ['employees', 'legal_name'], 'team' => ['teams', 'name'], 'unit' => ['units', 'name']] as $kind => [$table, $column]) {
            $ids = [];
            foreach ($keys as $key) {
                if (str_starts_with($key, $kind.':')) {
                    $ids[] = (int) substr($key, strlen($kind) + 1);
                }
            }
            if ($ids === []) {
                continue;
            }
            foreach (DB::table($table)->where('organization_id', $organization->id)->whereIntegerInRaw('id', $ids)->pluck($column, 'id') as $id => $name) {
                $names[$kind.':'.$id] = (string) $name;
            }
        }

        return $names;
    }

    /** @return array<string,mixed> */
    private function scope(Request $request): array
    {
        return $request->validate([
            'version_id' => ['required', 'integer', 'min:1'], 'date' => ['required', 'date_format:Y-m-d'], 'scope' => ['required', 'in:individual,team,unit,organization'],
            'subject_id' => ['nullable', 'integer', 'min:1'], 'descendants' => ['sometimes', 'boolean'], 'mode' => ['required', 'in:individual,collective,both'],
        ]);
    }

    /** @param array<string,mixed> $props */
    private function page(Request $request, string $name, Organization $org, array $props): Response
    {
        $response = Inertia::render($name, ['organization' => ['name' => $org->name, 'slug' => $org->slug]] + $props)->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    private function actor(Request $request): Membership
    {
        $actor = $request->attributes->get('active_membership');
        abort_unless($actor instanceof Membership, 404);

        return $actor;
    }
}
