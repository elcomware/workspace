<?php

namespace Modules\Strategy\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Modules\Strategy\Actions\ExportReviewDocument;
use Modules\Strategy\Actions\SaveStrategyReview;
use Modules\Strategy\Models\StrategyReview;
use Modules\Strategy\Policies\StrategyPolicy;

final class ReviewController
{
    public function __construct(private readonly StrategyPolicy $policy) {}

    public function store(Request $request, Organization $organization, SaveStrategyReview $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $this->policy->manage($user, $organization), 403);
        $data = $this->validateReview($request);
        $data['generate_agenda'] = $request->boolean('generate_agenda', true);
        $action->handle($organization, $this->actor($request), null, $data);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Quarterly review created']);

        return back();
    }

    public function update(Request $request, Organization $organization, int $review, SaveStrategyReview $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $this->policy->manage($user, $organization), 403);
        $model = StrategyReview::query()->where('organization_id', $organization->id)->findOrFail($review);
        $action->handle($organization, $this->actor($request), $model, $this->validateReview($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Review updated']);

        return back();
    }

    public function export(Request $request, Organization $organization, int $review, ExportReviewDocument $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $this->policy->manage($user, $organization), 403);
        $model = StrategyReview::query()->where('organization_id', $organization->id)->findOrFail($review);
        $versionId = $action->handle($organization, $this->actor($request), $model);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Review exported to Document studio']);
        Inertia::flash('exportedDocumentVersionId', $versionId);

        return back();
    }

    /**
     * @return array{
     *     plan_id: int,
     *     title: string,
     *     quarter: string,
     *     scheduled_on: string,
     *     status: string,
     *     summary: string|null,
     *     agenda: list<array<string, mixed>>|null,
     *     decisions: list<array<string, mixed>>|null,
     *     actions: list<array<string, mixed>>|null,
     *     generate_agenda?: bool,
     * }
     */
    private function validateReview(Request $request): array
    {
        $d = $request->validate([
            'plan_id' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:180'],
            'quarter' => ['required', 'string', 'max:16'],
            'scheduled_on' => ['required', 'date'],
            'status' => ['nullable', Rule::in(['scheduled', 'in_progress', 'completed'])],
            'summary' => ['nullable', 'string', 'max:3000'],
            'agenda' => ['nullable', 'array'],
            'decisions' => ['nullable', 'array'],
            'actions' => ['nullable', 'array'],
        ]);

        /** @var list<array<string, mixed>>|null $agenda */
        $agenda = isset($d['agenda']) && is_array($d['agenda']) ? array_values($d['agenda']) : null;
        /** @var list<array<string, mixed>>|null $decisions */
        $decisions = isset($d['decisions']) && is_array($d['decisions']) ? array_values($d['decisions']) : null;
        /** @var list<array<string, mixed>>|null $actions */
        $actions = isset($d['actions']) && is_array($d['actions']) ? array_values($d['actions']) : null;

        return [
            'plan_id' => (int) $d['plan_id'],
            'title' => (string) $d['title'],
            'quarter' => (string) $d['quarter'],
            'scheduled_on' => (string) $d['scheduled_on'],
            'status' => isset($d['status']) ? (string) $d['status'] : 'scheduled',
            'summary' => isset($d['summary']) ? (string) $d['summary'] : null,
            'agenda' => $agenda,
            'decisions' => $decisions,
            'actions' => $actions,
        ];
    }

    private function actor(Request $request): Membership
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        return $membership;
    }
}
