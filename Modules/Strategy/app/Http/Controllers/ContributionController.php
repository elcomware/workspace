<?php

namespace Modules\Strategy\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Strategy\Services\ContributionCheckins;
use Modules\Strategy\Services\ContributionDefinitions;
use Modules\Strategy\Services\ContributionWorkspace;

final class ContributionController
{
    public function index(Request $request, Organization $organization, ContributionWorkspace $workspace): Response
    {
        $valid = $request->validate(['view' => ['nullable', 'in:mine,queue,all'], 'page' => ['nullable', 'integer', 'min:1'], 'open' => ['nullable', 'integer', 'min:1'], 'history_page' => ['nullable', 'integer', 'min:1'], 'checkin_page' => ['nullable', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:120'], 'source' => ['nullable', 'in:my-work']]);

        return Inertia::render('strategy/contributions', ['organization' => ['id' => $organization->id, 'name' => $organization->name, 'slug' => $organization->slug], 'source' => $valid['source'] ?? null] + $workspace->read($organization, $this->actor($request), $valid['view'] ?? 'mine', (int) ($valid['page'] ?? 1), isset($valid['open']) ? (int) $valid['open'] : null, (int) ($valid['history_page'] ?? 1), (int) ($valid['checkin_page'] ?? 1), $valid['search'] ?? '', ($valid['source'] ?? null) === 'my-work'));
    }

    public function choices(Request $request, Organization $organization, ContributionWorkspace $workspace): JsonResponse
    {
        $data = $request->validate(['kind' => ['required', 'in:scopes,subjects,objectives,indicators,parents'], 'scope' => ['nullable', 'in:organization,unit,team,employee'], 'subject' => ['nullable', 'integer', 'min:1'], 'objective' => ['nullable', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:120'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000']]);

        return response()->json($workspace->choices($organization, $this->actor($request), $data['kind'], $data['scope'] ?? 'organization', isset($data['subject']) ? (int) $data['subject'] : null, isset($data['objective']) ? (int) $data['objective'] : null, $data['search'] ?? '', (int) ($data['page'] ?? 1)))->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Organization $organization, ContributionDefinitions $service): RedirectResponse
    {
        $context = $this->returnContext($request);
        $record = $service->propose($organization, $this->actor($request), $request->only(['objective_id', 'indicator_id', 'parent_id', 'scope', 'subject_id', 'relationship', 'definition']));

        return $this->back($organization, $record->id, $context);
    }

    public function revise(Request $request, Organization $organization, string $contribution, ContributionDefinitions $service): RedirectResponse
    {
        $context = $this->returnContext($request);
        $data = $request->validate(['revision' => ['required', 'integer', 'min:1'], 'definition' => ['required', 'array']]);
        $service->revise($organization, $this->actor($request), (int) $contribution, (int) $data['revision'], $data['definition']);

        return $this->back($organization, (int) $contribution, $context);
    }

    public function submit(Request $request, Organization $organization, string $contribution, ContributionDefinitions $service): RedirectResponse
    {
        $context = $this->returnContext($request);
        $data = $request->validate(['revision' => ['required', 'integer', 'min:1']]);
        $service->submit($organization, $this->actor($request), (int) $contribution, (int) $data['revision']);

        return $this->back($organization, (int) $contribution, $context);
    }

    public function decide(Request $request, Organization $organization, string $contribution, ContributionDefinitions $service): RedirectResponse
    {
        $context = $this->returnContext($request);
        $data = $request->validate(['revision' => ['required', 'integer', 'min:1'], 'decision' => ['required', 'in:validated,returned'], 'reason' => ['nullable', 'string', 'max:1500']]);
        $service->decide($organization, $this->actor($request), (int) $contribution, (int) $data['revision'], $data['decision'], $data['reason'] ?? '');

        return $this->back($organization, (int) $contribution, $context, 'queue');
    }

    public function checkin(Request $request, Organization $organization, string $contribution, ContributionCheckins $service): RedirectResponse
    {
        $context = $this->returnContext($request);
        $data = $request->validate(['definition_id' => ['required', 'integer', 'min:1'], 'revision' => ['required', 'integer', 'min:0'], 'entry' => ['required', 'array']]);
        $service->submit($organization, $this->actor($request), (int) $contribution, (int) $data['definition_id'], (int) $data['revision'], $data['entry']);

        return $this->back($organization, (int) $contribution, $context);
    }

    public function decideCheckin(Request $request, Organization $organization, string $entry, ContributionCheckins $service): RedirectResponse
    {
        $context = $this->returnContext($request);
        $data = $request->validate(['decision' => ['required', 'in:validated,returned'], 'reason' => ['nullable', 'string', 'max:1500']]);
        $checkin = $service->decide($organization, $this->actor($request), (int) $entry, $data['decision'], $data['reason'] ?? '');

        return $this->back($organization, $checkin->contribution_id, $context, 'queue');
    }

    /** @return array<string,mixed> */
    private function returnContext(Request $request): array
    {
        return Validator::make($request->query(), [
            'view' => ['nullable', 'in:mine,queue,all'],
            'page' => ['nullable', 'integer', 'min:1'],
            'history_page' => ['nullable', 'integer', 'min:1'],
            'checkin_page' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:120'],
            'source' => ['nullable', 'in:my-work'],
        ])->validate();
    }

    /** @param array<string,mixed> $context */
    private function back(Organization $organization, int $id, array $context, string $view = 'mine'): RedirectResponse
    {
        return to_route('strategy.contributions.index', ['organization' => $organization->slug, 'open' => $id] + array_filter($context, fn ($value) => $value !== null) + ['view' => $view]);
    }

    private function actor(Request $request): Membership
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        return $membership;
    }
}
