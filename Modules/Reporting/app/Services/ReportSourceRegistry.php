<?php

namespace Modules\Reporting\Services;

use App\Contracts\Delivery\ProjectPortfolio;
use App\Contracts\Finance\BillingLedger;
use App\Contracts\People\StaffDirectory;
use App\Contracts\Sales\SalesFigures;
use App\Contracts\Strategy\Scorecard;
use App\Contracts\Strategy\ScorecardArea;
use App\Contracts\Support\ServiceDesk;
use App\Models\Organization;
use InvalidArgumentException;

/**
 * The only data saved reports may query. Every source reads another module's
 * figures through its core contract; no SQL is ever taken from the request.
 */
final class ReportSourceRegistry
{
    /** @var array<string, string> */
    public const array SOURCES = [
        'sales_pipeline' => 'Sales pipeline by stage',
        'delivery_tasks' => 'Delivery tasks by status',
        'finance_ledger' => 'Billing by movement',
        'people_headcount' => 'Current colleagues by unit',
        'support_tickets' => 'Support tickets by status',
        'strategy_kpis' => 'Strategic indicators by area',
    ];

    /** @var array<int, string> */
    public const array CHART_TYPES = ['bar', 'ring', 'line', 'table'];

    public function __construct(
        private readonly SalesFigures $sales,
        private readonly ProjectPortfolio $projects,
        private readonly BillingLedger $billing,
        private readonly StaffDirectory $staff,
        private readonly ServiceDesk $support,
        private readonly Scorecard $scorecard,
    ) {}

    public function assertValidSource(string $source): void
    {
        if (! array_key_exists($source, self::SOURCES)) {
            throw new InvalidArgumentException("Report source [{$source}] is not in the server whitelist.");
        }
    }

    /**
     * @return list<array{label: string, value: int}>
     */
    public function aggregate(Organization $organization, string $source): array
    {
        $this->assertValidSource($source);
        $id = $organization->id;

        $counts = match ($source) {
            'sales_pipeline' => $this->sales->stageCounts($id),
            'delivery_tasks' => $this->projects->taskStatusCounts($id),
            'finance_ledger' => $this->billingCounts($id),
            'people_headcount' => $this->headcount($id),
            'support_tickets' => $this->tickets($id),
            'strategy_kpis' => $this->indicators($id),
            default => throw new InvalidArgumentException("Report source [{$source}] is not in the server whitelist."),
        };

        $series = [];
        foreach ($counts as $label => $value) {
            $series[] = ['label' => (string) $label, 'value' => $value];
        }

        return $series;
    }

    /** @return array<string, int> */
    private function billingCounts(int $organizationId): array
    {
        $counts = [];
        foreach ($this->billing->movements($organizationId) as $movement) {
            $label = $movement->kind === 'invoice' ? 'Invoices issued' : 'Receipts';
            $counts[$label] = ($counts[$label] ?? 0) + 1;
        }

        return $counts;
    }

    /** @return array<string, int> */
    private function headcount(int $organizationId): array
    {
        $counts = [];
        foreach ($this->staff->forOrganization($organizationId) as $member) {
            $unit = $member->unit ?? 'Unassigned';
            $counts[$unit] = ($counts[$unit] ?? 0) + 1;
        }
        ksort($counts);

        return $counts;
    }

    /** @return array<string, int> */
    private function tickets(int $organizationId): array
    {
        $open = $this->support->openRequests($organizationId);

        return $open->total > 0 ? ['Open' => $open->count, 'Resolved' => $open->total - $open->count] : [];
    }

    /** @return array<string, int> */
    private function indicators(int $organizationId): array
    {
        $counts = [];
        foreach ($this->scorecard->year($organizationId, (int) now()->format('Y'))->areas as $area) {
            /** @var ScorecardArea $area */
            $counts[$area->name] = $area->total;
        }

        return $counts;
    }
}
