<?php

namespace Modules\Strategy\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Modules\Strategy\Actions\RecordKeyResultCheckin;
use Modules\Strategy\Actions\SaveKeyResult;
use Modules\Strategy\Actions\SaveObjectiveLink;
use Modules\Strategy\Actions\SaveObjectiveOkr;
use Modules\Strategy\Models\KeyResult;
use Modules\Strategy\Models\Objective;
use Modules\Strategy\Models\ObjectiveLink;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Policies\StrategyPolicy;

final class ObjectiveController
{
    public function __construct(private readonly StrategyPolicy $policy) {}

    public function store(Request $request, Organization $organization, SaveObjectiveOkr $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $this->policy->manage($user, $organization), 403);
        $action->handle($organization, $this->actor($request), null, $this->validateObjective($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Objective created']);

        return back();
    }

    public function update(Request $request, Organization $organization, int $objective, SaveObjectiveOkr $action): RedirectResponse
    {
        $model = Objective::query()->where('organization_id', $organization->id)->findOrFail($objective);
        $user = $request->user();
        $actor = $this->actor($request);
        abort_unless($user !== null && $this->policy->updateObjective($user, $organization, $actor, $model), 403);
        $action->handle($organization, $actor, $model, $this->validateObjective($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Objective updated']);

        return back();
    }

    public function storeKeyResult(Request $request, Organization $organization, int $objective, SaveKeyResult $action): RedirectResponse
    {
        $obj = Objective::query()->where('organization_id', $organization->id)->findOrFail($objective);
        $user = $request->user();
        $actor = $this->actor($request);
        abort_unless($user !== null && $this->policy->updateObjective($user, $organization, $actor, $obj), 403);
        $action->handle($organization, $actor, $obj, null, $this->validateKeyResult($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Key result added']);

        return back();
    }

    public function updateKeyResult(Request $request, Organization $organization, int $keyResult, SaveKeyResult $action): RedirectResponse
    {
        $kr = KeyResult::query()->where('organization_id', $organization->id)->findOrFail($keyResult);
        $obj = Objective::query()->where('organization_id', $organization->id)->findOrFail($kr->objective_id);
        $user = $request->user();
        $actor = $this->actor($request);
        abort_unless($user !== null && $this->policy->recordCheckin($user, $organization, $actor, $kr), 403);
        $action->handle($organization, $actor, $obj, $kr, $this->validateKeyResult($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Key result updated']);

        return back();
    }

    public function storeCheckin(Request $request, Organization $organization, int $keyResult, RecordKeyResultCheckin $action): RedirectResponse
    {
        $kr = KeyResult::query()->where('organization_id', $organization->id)->findOrFail($keyResult);
        $user = $request->user();
        $actor = $this->actor($request);
        abort_unless($user !== null && $this->policy->recordCheckin($user, $organization, $actor, $kr), 403);

        $d = $request->validate([
            'observed_on' => ['required', 'date', 'before_or_equal:today'],
            'value' => ['required', 'numeric', 'min:-1000000000', 'max:1000000000000'],
            'confidence' => ['required', 'integer', 'min:0', 'max:100'],
            'comment' => ['nullable', 'string', 'max:1500'],
            'evidence_asset_id' => ['nullable', 'integer', 'min:1'],
            'evidence_title' => ['nullable', 'string', 'max:200'],
        ]);

        $action->handle($organization, $actor, $kr, [
            'observed_on' => (string) $d['observed_on'],
            'value' => (float) $d['value'],
            'confidence' => (int) $d['confidence'],
            'comment' => isset($d['comment']) ? (string) $d['comment'] : null,
            'evidence_asset_id' => isset($d['evidence_asset_id']) ? (int) $d['evidence_asset_id'] : null,
            'evidence_title' => isset($d['evidence_title']) ? (string) $d['evidence_title'] : null,
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Check-in recorded']);

        return back();
    }

    public function storeLink(Request $request, Organization $organization, int $plan, SaveObjectiveLink $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $this->policy->manage($user, $organization), 403);
        $planModel = StrategicPlan::query()->where('organization_id', $organization->id)->findOrFail($plan);
        $data = $request->validate([
            'from_objective_id' => ['required', 'integer', 'min:1'],
            'to_objective_id' => ['required', 'integer', 'min:1'],
            'label' => ['nullable', 'string', 'max:120'],
        ]);
        $action->create($organization, $this->actor($request), $planModel, (int) $data['from_objective_id'], (int) $data['to_objective_id'], isset($data['label']) ? (string) $data['label'] : null);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cause-effect link added']);

        return back();
    }

    public function destroyLink(Request $request, Organization $organization, int $link, SaveObjectiveLink $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $this->policy->manage($user, $organization), 403);
        $model = ObjectiveLink::query()->where('organization_id', $organization->id)->findOrFail($link);
        $action->delete($organization, $this->actor($request), $model);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Link removed']);

        return back();
    }

    /**
     * @return array{
     *     plan_id: int,
     *     title: string,
     *     description: string|null,
     *     perspective_id: int|null,
     *     unit_id: int,
     *     owner_id: int,
     *     parent_id: int|null,
     *     year: int|null,
     *     period: string|null,
     *     level: string|null,
     *     team_name: string|null,
     *     confidence: int|null,
     *     status: string|null,
     *     due_on: string|null,
     *     weight: float|null,
     * }
     */
    private function validateObjective(Request $request): array
    {
        $d = $request->validate([
            'plan_id' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:1500'],
            'perspective_id' => ['nullable', 'integer', 'min:1'],
            'unit_id' => ['required', 'integer', 'min:1'],
            'owner_id' => ['required', 'integer', 'min:1'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'year' => ['nullable', 'integer', 'min:1900', 'max:2200'],
            'period' => ['nullable', 'string', 'max:24'],
            'level' => ['nullable', Rule::in(['company', 'unit', 'team'])],
            'team_name' => ['nullable', 'string', 'max:120'],
            'confidence' => ['nullable', 'integer', 'min:0', 'max:100'],
            'status' => ['nullable', Rule::in(['on_track', 'at_risk', 'off_track', 'achieved'])],
            'due_on' => ['nullable', 'date'],
            'weight' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        return [
            'plan_id' => (int) $d['plan_id'],
            'title' => (string) $d['title'],
            'description' => isset($d['description']) ? (string) $d['description'] : null,
            'perspective_id' => isset($d['perspective_id']) ? (int) $d['perspective_id'] : null,
            'unit_id' => (int) $d['unit_id'],
            'owner_id' => (int) $d['owner_id'],
            'parent_id' => isset($d['parent_id']) ? (int) $d['parent_id'] : null,
            'year' => isset($d['year']) ? (int) $d['year'] : null,
            'period' => isset($d['period']) ? (string) $d['period'] : null,
            'level' => isset($d['level']) ? (string) $d['level'] : null,
            'team_name' => isset($d['team_name']) ? (string) $d['team_name'] : null,
            'confidence' => isset($d['confidence']) ? (int) $d['confidence'] : null,
            'status' => isset($d['status']) ? (string) $d['status'] : null,
            'due_on' => isset($d['due_on']) ? (string) $d['due_on'] : null,
            'weight' => isset($d['weight']) ? (float) $d['weight'] : null,
        ];
    }

    /**
     * @return array{
     *     title: string,
     *     owner_id: int|null,
     *     metric_type: string,
     *     unit: string,
     *     baseline: float,
     *     target: float,
     *     current_value: float|null,
     *     direction: string,
     *     method: string,
     *     confidence: int|null,
     *     weight: float|null,
     *     due_on: string|null,
     * }
     */
    private function validateKeyResult(Request $request): array
    {
        $d = $request->validate([
            'title' => ['required', 'string', 'max:220'],
            'owner_id' => ['nullable', 'integer', 'min:1'],
            'metric_type' => ['required', Rule::in(['percent', 'number', 'currency', 'boolean'])],
            'unit' => ['required', 'string', 'max:32'],
            'baseline' => ['required', 'numeric', 'min:-1000000000', 'max:1000000000000'],
            'target' => ['required', 'numeric', 'min:-1000000000', 'max:1000000000000'],
            'current_value' => ['nullable', 'numeric', 'min:-1000000000', 'max:1000000000000'],
            'direction' => ['required', Rule::in(['increase', 'decrease', 'maintain'])],
            'method' => ['required', Rule::in(['latest', 'average', 'sum'])],
            'confidence' => ['nullable', 'integer', 'min:0', 'max:100'],
            'weight' => ['nullable', 'numeric', 'min:0.01', 'max:100'],
            'due_on' => ['nullable', 'date'],
        ]);

        return [
            'title' => (string) $d['title'],
            'owner_id' => isset($d['owner_id']) ? (int) $d['owner_id'] : null,
            'metric_type' => (string) $d['metric_type'],
            'unit' => (string) $d['unit'],
            'baseline' => (float) $d['baseline'],
            'target' => (float) $d['target'],
            'current_value' => isset($d['current_value']) ? (float) $d['current_value'] : null,
            'direction' => (string) $d['direction'],
            'method' => (string) $d['method'],
            'confidence' => isset($d['confidence']) ? (int) $d['confidence'] : null,
            'weight' => isset($d['weight']) ? (float) $d['weight'] : null,
            'due_on' => isset($d['due_on']) ? (string) $d['due_on'] : null,
        ];
    }

    private function actor(Request $request): Membership
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        return $membership;
    }
}
