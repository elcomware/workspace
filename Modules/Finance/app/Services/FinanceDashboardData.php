<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\AccessControl;
use App\Contracts\Access\LegalEntitySummary;
use App\Contracts\Delivery\ProjectPortfolio;
use App\Contracts\Payroll\PayrollLedger;
use App\Contracts\Sales\ClientAccounts;
use App\Contracts\Sales\SalesFigures;
use App\Models\Membership;
use App\Models\Organization;

/** Projects, invoices and ledger postings for the sales invoices and reports sections. */
final class FinanceDashboardData
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly ClientAccounts $clients,
        private readonly ProjectPortfolio $portfolio,
        private readonly SalesFigures $sales,
        private readonly PayrollLedger $payroll,
        private readonly BillingBook $book,
    ) {}

    /** @return list<string> */
    public function permissions(Membership $membership): array
    {
        return array_values($this->access->effectivePermissionCodes($membership));
    }

    /**
     * The small set the journal screen needs: projects to tag lines with and the quick entry templates.
     *
     * @return array{projects: list<array<string, mixed>>, journalTypes: list<array{0: string, 1: string, 2: string, 3: string}>}
     */
    public function journalChoices(Organization $organization): array
    {
        return ['projects' => $this->projects($organization), 'journalTypes' => LedgerChart::JOURNAL_TYPES];
    }

    /** @return list<array<string, mixed>> */
    private function projects(Organization $organization): array
    {
        $accepted = $this->sales->acceptedValueByAccount($organization->id);
        $seen = [];
        $projects = [];
        foreach ($this->portfolio->projects($organization->id) as $p) {
            $projects[] = [
                'id' => (string) $p->id,
                'name' => $p->name,
                'client' => $p->client,
                'accountId' => $p->accountId,
                // An account's accepted proposals count once, against its first project.
                'accepted' => isset($accepted[$p->accountId]) && ! isset($seen[$p->accountId]) ? $accepted[$p->accountId] : null,
            ];
            $seen[$p->accountId] = true;
        }

        return $projects;
    }

    /**
     * @param  list<string>  $permissions
     * @return array<string, mixed>
     */
    public function billing(Organization $organization, LegalEntitySummary $entity, array $permissions, bool $withPostings): array
    {
        $projects = $this->projects($organization);
        $canReadFrozen = in_array('finance.manage', $permissions, true) || in_array('access.manage', $permissions, true);
        $invoices = $this->book->invoices($organization->id, $entity->id, $canReadFrozen);
        // The posting projection consumes only the base billing fields. Reuse the
        // authorized read; do not fetch the same documents again for reports.
        $postings = $withPostings ? $this->book->postings($organization->id, $entity->id, $entity->isPrimary, $invoices) : [];
        $names = $this->clients->names($organization->id);
        foreach ($invoices as $n => $invoice) {
            $invoices[$n]['client'] = $names[$invoice['accountId']] ?? 'Unlinked';
        }
        $all = in_array('access.manage', $permissions, true);

        return [
            'projects' => $projects,
            'invoices' => $invoices,
            'postings' => $postings,
            'accounts' => array_map(static fn (array $a): string => $a[0], LedgerChart::ROLES) + ['vat_collected' => 'VAT collected'],
            'journalTypes' => LedgerChart::JOURNAL_TYPES,
            'payrollAwaiting' => $this->payroll->awaitingApproval($organization->id),
            'canPayroll' => $all || in_array('payroll.manage', $permissions, true) || in_array('finance.manage', $permissions, true),
            'canProjects' => $all || in_array('delivery.view', $permissions, true) || in_array('delivery.manage', $permissions, true),
            'today' => now()->toDateString(),
        ];
    }
}
