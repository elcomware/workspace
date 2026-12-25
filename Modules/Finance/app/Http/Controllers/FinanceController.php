<?php

namespace Modules\Finance\Http\Controllers;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\LegalEntitySummary;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Finance\Actions\IssueInvoices;
use Modules\Finance\Actions\PostTypedJournalEntry;
use Modules\Finance\Actions\RecordInvoicePayment;
use Modules\Finance\Actions\SaveInvoiceDraft;
use Modules\Finance\Models\Invoice;
use Modules\Finance\Services\FinanceEntities;
use Modules\Finance\Services\FinanceSection;

final class FinanceController
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly FinanceEntities $entities,
    ) {}

    public function index(Request $request, Organization $organization, FinanceSection $sections): Response
    {
        /** @var Membership $membership */
        $membership = $request->attributes->get('active_membership');
        $entity = $this->entities->current($request, $organization);
        // The cash bridge is a read of the posted books, including an unprepared entity.
        if (! ($request->input('section') === 'banking' && $request->input('view') === 'provider-clearing')
            && ! ($request->input('section') === 'invoices' && $request->input('view') === 'order-income-policies')
            && ($request->input('section') !== 'reports' || ! in_array($request->input('view'), ['cash-bridge', 'cash-scenario'], true))) {
            $this->entities->prepare($organization, $entity);
        }

        $props = $sections->props($request, $organization, $membership, $entity);
        // Use the already-authoritative section, never a caller-controlled component.
        $data = $props['data'] ?? null;
        $component = match ($props['section']) {
            'banking' => 'finance/banking',
            'invoices' => 'finance/invoices',
            'reports' => is_array($data) && ($data['reportView'] ?? null) === 'income'
                ? 'finance/income-report'
                : 'finance/reports',
            'journals', 'ledger', 'trial-balance', 'chart', 'assets', 'periods' => 'finance/books',
            default => 'finance/index',
        };

        return Inertia::render($component, $props);
    }

    public function storeInvoice(Request $request, Organization $organization, SaveInvoiceDraft $action): RedirectResponse
    {
        $actor = $this->manager($request, $organization);
        $action->handle($organization, $actor, $this->invoiceInput($request), null, $this->entity($request, $organization)->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Invoice draft saved']);

        return back();
    }

    public function updateInvoice(Request $request, Organization $organization, Invoice $invoice, SaveInvoiceDraft $action): RedirectResponse
    {
        $actor = $this->manager($request, $organization);
        abort_unless($invoice->organization_id === $organization->id, 404);
        $action->handle($organization, $actor, $this->invoiceInput($request), $invoice);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Invoice draft saved']);

        return back();
    }

    public function issueInvoices(Request $request, Organization $organization, IssueInvoices $action): RedirectResponse
    {
        $actor = $this->manager($request, $organization);
        $request->validate(['ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer']]);
        /** @var list<int> $ids */
        $ids = array_values(array_map('intval', (array) $request->input('ids')));
        $count = $action->handle($organization, $actor, $ids);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Issued '.$count.' invoice(s)']);

        return back();
    }

    public function storePayment(Request $request, Organization $organization, Invoice $invoice, RecordInvoicePayment $action): RedirectResponse
    {
        $actor = $this->manager($request, $organization);
        abort_unless($invoice->organization_id === $organization->id, 404);
        $request->validate([
            'amount' => ['required', 'numeric', 'min:1', 'max:999999999999'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:80'],
        ]);
        $action->handle($organization, $actor, $invoice, [
            'amount' => $request->string('amount')->toString(),
            'date' => $request->string('date')->toString(),
            'reference' => $request->filled('reference') ? $request->string('reference')->toString() : null,
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Payment recorded against '.$invoice->reference]);

        return back();
    }

    public function storeJournal(Request $request, Organization $organization, PostTypedJournalEntry $action): RedirectResponse
    {
        $actor = $this->manager($request, $organization);
        $request->validate([
            'kind' => ['required_without:reverses', 'nullable', 'string', 'max:60'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required_without:reverses', 'nullable', 'numeric', 'min:1', 'max:1000000000000'],
            'reference' => ['nullable', 'string', 'max:48'],
            'memo' => ['required', 'string', 'max:500'],
            'project' => ['nullable', 'integer'],
            'reverses' => ['nullable', 'integer'],
        ]);
        $entry = $action->handle($organization, $actor, [
            'kind' => $request->string('kind')->toString(),
            'date' => $request->string('date')->toString(),
            'amount' => (string) $request->input('amount', '0'),
            'memo' => $request->string('memo')->toString(),
            'project_id' => $request->filled('project') ? $request->integer('project') : null,
            'reverses' => $request->filled('reverses') ? $request->integer('reverses') : null,
            'legal_entity_id' => $this->entity($request, $organization)->id,
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Posted journal entry · '.$entry->reference]);

        return back();
    }

    public function entity(Request $request, Organization $organization): LegalEntitySummary
    {
        return $this->entities->current($request, $organization);
    }

    public function manager(Request $request, Organization $organization): Membership
    {
        abort_unless($this->access->hasPermission($request->user(), $organization, 'finance.manage'), 403);
        $membership = $request->attributes->get('active_membership');
        abort_unless($membership instanceof Membership, 404);

        return $membership;
    }

    /** @return array{project_id: int, title: string, amount: float, due: string} */
    private function invoiceInput(Request $request): array
    {
        $request->validate([
            'projectId' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:160'],
            'amount' => ['required', 'numeric', 'min:1', 'max:999999999999'],
            'due' => ['required', 'date_format:Y-m-d'],
        ]);

        return [
            'project_id' => $request->integer('projectId'),
            'title' => $request->string('title')->toString(),
            'amount' => (float) $request->input('amount'),
            'due' => Date::parse($request->string('due')->toString())->toDateString(),
        ];
    }
}
