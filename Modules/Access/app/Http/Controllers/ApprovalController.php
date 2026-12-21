<?php

namespace Modules\Access\Http\Controllers;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Modules\Access\Actions\CreateApprovalRequest;
use Modules\Access\Actions\DecideApprovalStep;
use Modules\Access\Models\ApprovalRequest;
use Modules\Access\Models\ApprovalStep;

final class ApprovalController
{
    public function store(Request $request, Organization $organization, CreateApprovalRequest $action): RedirectResponse
    {
        Gate::authorize('requestApproval', $organization);

        $request->validate([
            'subject' => ['required', 'string', 'max:180'],
            'approver_ids' => ['required', 'array', 'min:1'],
            'approver_ids.*' => ['integer', 'min:1'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'subject' => $request->string('subject')->toString(),
            'approver_ids' => array_values(array_map(
                static fn (mixed $id): int => is_numeric($id) ? (int) $id : 0,
                $request->array('approver_ids'),
            )),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Approval request submitted.']);

        return back();
    }

    public function decide(
        Request $request,
        Organization $organization,
        ApprovalRequest $approvalRequest,
        ApprovalStep $step,
        DecideApprovalStep $action,
    ): RedirectResponse {
        Gate::authorize('decideApproval', $organization);

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, $approvalRequest, $step, $data['decision'], $data['reason'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Approval decision recorded.']);

        return back();
    }
}
