<?php

namespace Modules\Performance\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Performance\Actions\CreateReviewCycle;
use Modules\Performance\Services\PerformanceDashboardData;

final class PerformanceController
{
    public function __construct(private readonly AccessControl $access) {}

    public function index(Request $request, Organization $organization, PerformanceDashboardData $data): Response
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        return Inertia::render('performance/index', $data->forOrganization($organization, $membership));
    }

    public function storeCycle(Request $request, Organization $organization, CreateReviewCycle $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'performance.manage'), 403);
        $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'annual_plan_id' => ['required', 'integer', 'min:1'],
            'starts' => ['required', 'date'],
            'ends' => ['required', 'date', 'after_or_equal:starts'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'name' => $request->string('name')->toString(),
            'annual_plan_id' => $request->integer('annual_plan_id'),
            'starts' => $request->string('starts')->toString(),
            'ends' => $request->string('ends')->toString(),
            'status' => 'open',
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Review cycle created.')]);

        return back();
    }
}
