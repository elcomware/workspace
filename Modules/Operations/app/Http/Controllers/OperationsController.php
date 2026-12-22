<?php

namespace Modules\Operations\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\ProcurementApprovals;
use App\Contracts\Delivery\ProjectPortfolio;
use App\Contracts\Sales\ClientAccounts;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Operations\Actions\CreatePurchaseOrder;
use Modules\Operations\Models\PurchaseOrder;

final class OperationsController
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly ProcurementApprovals $approvals,
        private readonly ClientAccounts $accounts,
        private readonly ProjectPortfolio $portfolio,
    ) {}

    public function index(Request $request, Organization $organization): Response
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'operations.manage'), 403);
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');
        $orders = PurchaseOrder::query()
            ->where('organization_id', $organization->id)
            ->with(['lines'])
            ->orderByDesc('ordered_on')
            ->get();
        $approvalStatuses = $this->approvals->statuses($organization, $membership, array_values(array_filter($orders->map(static fn (PurchaseOrder $order): ?int => $order->approval_id)->all(), static fn (?int $id): bool => $id !== null)));

        $permissions = $this->access->effectivePermissionCodes($membership);
        $canManage = in_array('operations.manage', $permissions, true) || in_array('access.manage', $permissions, true);

        $vendors = $this->accounts->names($organization->id);
        $projects = [];
        foreach ($this->portfolio->projects($organization->id) as $project) {
            $projects[$project->id] = $project->name;
        }

        return Inertia::render('operations/index', [
            'organization' => ['id' => $organization->id, 'name' => $organization->name, 'slug' => $organization->slug, 'currency' => $organization->currency],
            'orders' => $orders->map(static function (PurchaseOrder $po) use ($approvalStatuses, $vendors, $projects): array {
                $total = 0.0;
                foreach ($po->lines as $l) {
                    $total += (float) $l->quantity * (float) $l->unit_price;
                }

                return [
                    'id' => $po->id,
                    'reference' => $po->reference,
                    'vendor_id' => $po->vendor_id,
                    'vendor_name' => $vendors[$po->vendor_id] ?? '—',
                    'project_id' => $po->project_id,
                    'project_name' => $po->project_id !== null ? ($projects[$po->project_id] ?? '') : '',
                    'description' => (string) ($po->lines->first()->description ?? ''),
                    'lines_count' => $po->lines->count(),
                    'currency' => $po->currency,
                    'ordered_on' => $po->ordered_on->toDateString(),
                    'status' => $po->status,
                    'approval_status' => $po->approval_id === null ? 'not_submitted' : ($approvalStatuses[$po->approval_id]['status'] ?? 'unknown'),
                    'canSubmit' => $po->approval_id === null && $po->status === 'draft',
                    'canReview' => $po->approval_id !== null && ($approvalStatuses[$po->approval_id]['assigned'] ?? false),
                    'total' => number_format($total, 2, '.', ''),
                ];
            })->values()->all(),
            'vendors' => array_map(static fn (int $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($vendors), array_values($vendors)),
            'projects' => array_map(static fn (int $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($projects), array_values($projects)),
            'canManage' => $canManage,
            'reviewerChoices' => $this->approvals->reviewerChoices($organization, $membership),
        ]);
    }

    public function storeOrder(Request $request, Organization $organization, CreatePurchaseOrder $action): RedirectResponse
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'operations.manage'), 403);
        $request->validate([
            'vendor_id' => ['required', 'integer', 'min:1'],
            'reference' => ['nullable', 'string', 'max:64'],
            'currency' => ['required', 'string', 'size:3'],
            'ordered_on' => ['required', 'date'],
            'description' => ['required', 'string', 'max:300'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'project_id' => ['nullable', 'integer'],
        ]);
        $projectId = $request->filled('project_id') ? $request->integer('project_id') : null;
        if ($projectId !== null && ! in_array($projectId, array_map(static fn ($p): int => $p->id, $this->portfolio->projects($organization->id)), true)) {
            return back()->withErrors(['project_id' => 'Choose a project of this organisation.']);
        }

        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $action->handle($organization, $actor, [
            'vendor_id' => $request->integer('vendor_id'),
            'project_id' => $projectId,
            'currency' => $request->string('currency')->toString(),
            'ordered_on' => $request->string('ordered_on')->toString(),
            'lines' => [[
                'description' => $request->string('description')->toString(),
                'quantity' => $request->string('quantity')->toString(),
                'unit_price' => $request->string('unit_price')->toString(),
            ]],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Purchase order draft saved.')]);

        return back();
    }
}
