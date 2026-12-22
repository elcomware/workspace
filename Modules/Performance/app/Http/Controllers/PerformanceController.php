<?php

namespace Modules\Performance\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Performance\Actions\CreateReviewCycle;
use Modules\Performance\Services\PerformanceDashboardData;
use Modules\Performance\Services\ReviewRoster;

final class PerformanceController
{
    public function __construct(private readonly AccessControl $access) {}

    public function index(Request $request, Organization $organization, PerformanceDashboardData $data): Response
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');

        return Inertia::render('performance/index', $data->forOrganization($organization, $membership));
    }

    public function reviewRoster(Request $request, Organization $organization, PerformanceDashboardData $data, ReviewRoster $roster): JsonResponse
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');
        abort_unless($data->canManage($membership), 403);

        $valid = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'scope' => ['required', 'in:individual,team,unit,organization'],
            'subject_id' => ['required_unless:scope,organization', 'prohibited_if:scope,organization', 'nullable', 'integer', 'min:1'],
            'include_descendants' => ['sometimes', 'boolean'],
        ]);
        $preview = $roster->preview(
            $organization->id,
            (string) $valid['date'],
            (string) $valid['scope'],
            isset($valid['subject_id']) ? (int) $valid['subject_id'] : null,
            $request->boolean('include_descendants'),
        );
        abort_if($preview === null, 404);

        return response()->json($preview)->header('Cache-Control', 'private, no-store');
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
