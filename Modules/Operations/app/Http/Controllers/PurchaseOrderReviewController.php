<?php

namespace Modules\Operations\Http\Controllers;

use App\Contracts\Access\ProcurementApprovals;
use App\Contracts\Sales\ClientAccounts;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Operations\Actions\SubmitPurchaseOrderForReview;
use Modules\Operations\Models\PurchaseOrder;

final class PurchaseOrderReviewController
{
    public function submit(Request $request, Organization $organization, PurchaseOrder $order, SubmitPurchaseOrderForReview $submit): RedirectResponse
    {
        abort_unless($order->organization_id === $organization->id, 404);
        $request->validate(['reviewer_id' => ['required', 'integer', 'min:1']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $submit->handle($organization, $actor, $order, $request->integer('reviewer_id'));

        return back();
    }

    public function show(Request $request, Organization $organization, PurchaseOrder $order, ProcurementApprovals $approvals, ClientAccounts $accounts): Response
    {
        abort_unless($order->organization_id === $organization->id, 404);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');
        $state = $order->approval_id === null ? null : $approvals->assignedState($organization, $actor, $order->approval_id, SubmitPurchaseOrderForReview::binding($order));
        abort_unless($state !== null, 403);

        $total = DB::getDriverName() === 'pgsql'
            ? $order->lines()->where('organization_id', $organization->id)->selectRaw('CAST(SUM(quantity * unit_price) AS TEXT) AS total')->value('total')
            : null;

        return Inertia::render('operations/review', [
            'order' => ['id' => $order->id, 'reference' => $order->reference, 'vendor' => $accounts->names($organization->id)[$order->vendor_id] ?? '—',
                'currency' => $order->currency, 'orderedOn' => $order->ordered_on->toDateString(), 'total' => is_string($total) ? $total : null,
                'lines' => $order->lines()->where('organization_id', $organization->id)->orderBy('id')->get()->map(static fn ($line): array => [
                    'description' => $line->description, 'quantity' => (string) $line->quantity, 'unitPrice' => (string) $line->unit_price,
                ])->all()],
            'state' => $state,
            'backUrl' => route('operations.index', ['organization' => $organization->slug], false),
            'decisionUrl' => route('operations.orders.review', ['organization' => $organization->slug, 'order' => $order->id], false),
        ]);
    }

    public function decide(Request $request, Organization $organization, PurchaseOrder $order, ProcurementApprovals $approvals): RedirectResponse
    {
        abort_unless($order->organization_id === $organization->id, 404);
        $request->validate(['decision' => ['required', 'in:approved,rejected'], 'reason' => ['nullable', 'string', 'max:500']]);
        /** @var Membership $actor */
        $actor = $request->attributes->get('active_membership');

        DB::transaction(function () use ($organization, $actor, $order, $approvals, $request): void {
            $current = PurchaseOrder::query()->where('organization_id', $organization->id)->whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless($current->approval_id !== null, 403);
            $approvals->decide($organization, $actor, $current->approval_id, SubmitPurchaseOrderForReview::binding($current), $request->string('decision')->toString(), $request->filled('reason') ? $request->string('reason')->toString() : null);
        });

        return back();
    }
}
