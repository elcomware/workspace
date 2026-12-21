<?php

namespace Modules\Strategy\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\Strategy\Actions\SavePerspective;
use Modules\Strategy\Models\StrategicPlan;
use Modules\Strategy\Models\StrategyPerspective;
use Modules\Strategy\Policies\StrategyPolicy;

final class PerspectiveController
{
    public function __construct(private readonly StrategyPolicy $policy) {}

    public function store(Request $request, Organization $organization, int $plan, SavePerspective $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $this->policy->manage($user, $organization), 403);
        $planModel = StrategicPlan::query()->where('organization_id', $organization->id)->findOrFail($plan);
        $action->handle($organization, $this->actor($request), $planModel, null, $this->validatePerspective($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Perspective saved']);

        return back();
    }

    public function update(Request $request, Organization $organization, int $perspective, SavePerspective $action): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user !== null && $this->policy->manage($user, $organization), 403);
        $model = StrategyPerspective::query()->where('organization_id', $organization->id)->findOrFail($perspective);
        $planModel = StrategicPlan::query()->where('organization_id', $organization->id)->findOrFail($model->plan_id);
        $action->handle($organization, $this->actor($request), $planModel, $model, $this->validatePerspective($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Perspective updated']);

        return back();
    }

    /** @return array{name: string, description: string|null, color_token: string, position: int} */
    private function validatePerspective(Request $request): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:240'],
            'color_token' => ['nullable', 'string', 'max:32'],
            'position' => ['nullable', 'integer', 'min:0', 'max:20'],
        ]);

        return [
            'name' => (string) $d['name'],
            'description' => isset($d['description']) ? (string) $d['description'] : null,
            'color_token' => isset($d['color_token']) ? (string) $d['color_token'] : '--chart-1',
            'position' => isset($d['position']) ? (int) $d['position'] : 0,
        ];
    }

    private function actor(Request $request): Membership
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        return $membership;
    }
}
