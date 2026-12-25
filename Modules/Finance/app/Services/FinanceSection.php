<?php

namespace Modules\Finance\Services;

use App\Contracts\Access\LegalEntitySummary;
use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Http\Request;
use Modules\Finance\Models\FiscalPeriod;
use Modules\Finance\Models\LedgerAccount;

/** The props of the Finance page: what every section shares, plus the data of the section being shown. */
final class FinanceSection
{
    public const array SECTIONS = ['overview', 'banking', 'invoices', 'journals', 'ledger', 'trial-balance', 'chart', 'assets', 'periods', 'reports'];

    public function __construct(
        private readonly FinanceEntities $entities,
        private readonly FinanceDashboardData $dashboard,
        private readonly OverviewData $overview,
        private readonly BankingData $banking,
        private readonly AssetsData $assets,
        private readonly PeriodsData $periods,
        private readonly ChartData $chart,
        private readonly JournalList $journals,
        private readonly EntryDetail $entryDetail,
        private readonly LedgerReports $reports,
        private readonly FiscalCalendar $calendar,
    ) {}

    /** @return array<string, mixed> */
    public function props(Request $request, Organization $organization, Membership $membership, LegalEntitySummary $entity): array
    {
        $section = $request->string('section')->toString();
        $section = in_array($section, self::SECTIONS, true) ? $section : 'overview';
        $permissions = $this->dashboard->permissions($membership);
        $canManage = in_array('finance.manage', $permissions, true) || in_array('access.manage', $permissions, true);
        $today = now()->toDateString();

        $period = FiscalPeriod::query()->ofEntity($organization->id, $entity->id)->whereDate('starts', '<=', $today)->whereDate('ends', '>=', $today)->first();
        $rules = $this->entities->rules($entity);

        $props = [
            'organization' => ['id' => $organization->id, 'name' => $organization->name, 'slug' => $organization->slug, 'currency' => $organization->currency],
            'entity' => [
                'id' => $entity->id, 'name' => $entity->name, 'country' => $entity->country, 'currency' => $entity->currency, 'legalForm' => $entity->legalForm,
                'packCode' => $entity->packCode, 'fiscalYearStartMonth' => $entity->fiscalYearStartMonth, 'isPrimary' => $entity->isPrimary,
            ],
            'entities' => array_map(static fn (LegalEntitySummary $e): array => ['id' => $e->id, 'name' => $e->name, 'country' => $e->country, 'isPrimary' => $e->isPrimary], $this->entities->all($organization)),
            'rules' => $rules,
            'section' => $section,
            'canManage' => $canManage,
            'today' => $today,
            'period' => $period instanceof FiscalPeriod ? ['id' => $period->id, 'starts' => $period->starts->toDateString(), 'ends' => $period->ends->toDateString(), 'status' => $period->status] : null,
            'meId' => $membership->id,
        ];

        $open = $request->integer('open') ?: null;
        $entry = $open !== null && in_array($section, ['journals', 'ledger'], true) ? $this->entryDetail->find($organization->id, $entity->id, $open) : null;

        try {
            return $props + ['data' => $this->data($section, $request, $organization, $entity, $permissions, $today, $entry), 'reportIssue' => null];
        } catch (ReportCurrencyMismatch|InvalidLedgerRange|AccountingYearNotRecorded $issue) {
            $explicitFrom = $request->filled('from') ? InvalidLedgerRange::input($request->input('from')) : '';
            $displayFrom = $issue->from ?? $explicitFrom;
            if ($displayFrom === '' && $issue instanceof ReportCurrencyMismatch && in_array($section, ['ledger', 'trial-balance'], true)) {
                $displayFrom = $this->calendar->window($organization->id, $entity->id, $issue->through, $entity->fiscalYearStartMonth)->start ?? '';
            }
            $filters = match ($section) {
                'ledger' => [
                    'accountChoices' => $this->accountChoices($organization->id, $entity->id, false),
                    'accountId' => $issue->accountId,
                    'from' => $displayFrom,
                    'explicitFrom' => $explicitFrom,
                    'to' => $issue->through,
                    'entry' => $entry,
                ],
                'trial-balance' => [
                    'asAt' => InvalidLedgerRange::validDate($issue->through) ? $issue->through : '',
                    'yearStart' => $displayFrom,
                    'explicitFrom' => $explicitFrom,
                    'hideEmpty' => $request->boolean('hide_empty', true),
                ],
                'banking' => $canManage ? [
                    'comparisonAccounts' => $this->banking->comparisonAccounts($organization->id, $entity->id),
                    'comparisonAvailability' => $this->banking->comparisonAvailability(),
                ] : [],
                default => [],
            };

            return $props + ['data' => (object) $filters, 'reportIssue' => $issue->state()];
        }
    }

    /**
     * @param  list<string>  $permissions
     * @param  array<string, mixed>|null  $entry
     * @return array<string, mixed>
     */
    private function data(string $section, Request $request, Organization $organization, LegalEntitySummary $entity, array $permissions, string $today, ?array $entry): array
    {
        $org = $organization->id;
        $requestedView = $request->input('view');
        $reportView = is_string($requestedView) && in_array($requestedView, ['income', 'balance', 'cash-flow', 'cash-bridge', 'cash-scenario', 'health', 'projects', 'ratios', 'postings'], true) ? $requestedView : 'income';

        return match ($section) {
            'overview' => $this->overview->forEntity(
                $org, $entity->id, $today, $entity->fiscalYearStartMonth, $entity->currency,
                in_array('finance.manage', $permissions, true) || in_array('access.manage', $permissions, true),
            ),
            'banking' => $requestedView === 'provider-clearing' ? ['bankingView' => 'provider-clearing'] : $this->banking->forEntity(
                $org, $entity->id, $today,
                in_array('finance.manage', $permissions, true) || in_array('access.manage', $permissions, true) ? $entity->currency : null,
                $entity->currency,
            ),
            'assets' => $this->assets->forEntity($org, $entity->id, $request, $entity->currency),
            'periods' => $this->periods->forEntity($org, $entity->id, $entity->fiscalYearStartMonth) + ['today' => $today],
            'chart' => ['accounts' => $this->chart->accounts($organization, $entity, $today), 'asAt' => $today],
            'invoices' => $requestedView === 'order-income-policies' ? ['invoiceView' => 'order-income-policies'] : ['billing' => $this->dashboard->billing($organization, $entity, $permissions, false)],
            'reports' => ['reportView' => $reportView] + (in_array($reportView, ['health', 'projects', 'ratios', 'postings'], true)
                ? ['billing' => $this->dashboard->billing($organization, $entity, $permissions, true)]
                : []),
            'journals' => $this->journalsData($request, $organization, $entity) + ['entry' => $entry],
            'ledger' => $this->ledgerData($request, $organization, $entity, $today) + ['entry' => $entry],
            'trial-balance' => $this->trialData($request, $org, $entity, $today),
            default => [],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function journalsData(Request $request, Organization $organization, LegalEntitySummary $entity): array
    {
        $roles = [];
        foreach (LedgerAccount::query()->ofEntity($organization->id, $entity->id)->whereNotNull('role')->get(['id', 'role']) as $account) {
            $roles[$account->role] = $account->id;
        }

        return [
            'table' => $this->journals->page($request, $organization->id, $entity->id),
            'accountChoices' => $this->accountChoices($organization->id, $entity->id),
            'roleAccounts' => $roles,
            'periods' => FiscalPeriod::query()->ofEntity($organization->id, $entity->id)->orderByDesc('starts')->get(['id', 'starts', 'ends', 'status'])
                ->map(fn (FiscalPeriod $p): array => ['id' => $p->id, 'starts' => $p->starts->toDateString(), 'status' => $p->status])->all(),
            'filters' => ['period' => $request->integer('period') ?: null, 'account' => $request->integer('account') ?: null],
            'billing' => $this->dashboard->journalChoices($organization),
        ];
    }

    /** @return array<string, mixed> */
    private function ledgerData(Request $request, Organization $organization, LegalEntitySummary $entity, string $today): array
    {
        $to = InvalidLedgerRange::input($request->input('to', $today));
        $accountId = $request->integer('account') ?: null;
        InvalidLedgerRange::check($entity->id, $accountId, $to, $to);
        $explicitFrom = $request->has('from') ? InvalidLedgerRange::input($request->input('from')) : null;
        $from = $explicitFrom
            ?? $this->calendar->reportStart($organization->id, $entity->id, $to, $entity->fiscalYearStartMonth, $accountId);
        InvalidLedgerRange::check($entity->id, $accountId, $from, $to);
        $ledger = null;
        if ($accountId !== null && LedgerAccount::query()->ofEntity($organization->id, $entity->id)->whereKey($accountId)->exists()) {
            $ledger = $this->reports->ledger($organization->id, $entity->id, $accountId, $from, $to, $request->integer('page', 1), 100, $entity->currency);
        }

        return ['accountChoices' => $this->accountChoices($organization->id, $entity->id, false), 'accountId' => $accountId, 'from' => $from, 'explicitFrom' => $explicitFrom ?? '', 'to' => $to, 'ledger' => $ledger];
    }

    /** @return array<string, mixed> */
    private function trialData(Request $request, int $organizationId, LegalEntitySummary $entity, string $today): array
    {
        $asAt = $request->has('as_at') ? InvalidLedgerRange::input($request->input('as_at')) : $today;
        $hide = $request->boolean('hide_empty', true);
        $from = $request->filled('from') ? InvalidLedgerRange::input($request->input('from')) : null;
        if (! InvalidLedgerRange::validDate($asAt)) {
            throw new InvalidLedgerRange($entity->id, null, $from ?? '', $asAt);
        }
        $yearStart = $from ?? $this->calendar->reportStart($organizationId, $entity->id, $asAt, $entity->fiscalYearStartMonth);
        InvalidLedgerRange::check($entity->id, null, $yearStart, $asAt);

        return [
            'trial' => $this->reports->trialBalance($organizationId, $entity->id, $asAt, $yearStart, $hide, $entity->currency),
            'asAt' => $asAt, 'yearStart' => $yearStart, 'explicitFrom' => $from ?? '', 'hideEmpty' => $hide,
        ];
    }

    /** @return array<int, array{value: int, label: string, postable: bool, active: bool}> */
    public function accountChoices(int $organizationId, int $entityId, bool $onlyPostable = true): array
    {
        return LedgerAccount::query()->ofEntity($organizationId, $entityId)->when($onlyPostable, fn ($q) => $q->where('postable', true)->where('active', true))
            ->orderBy('code')->get(['id', 'code', 'name', 'display_name', 'postable', 'active'])
            ->map(static fn (LedgerAccount $a): array => ['value' => $a->id, 'label' => $a->code.' · '.($a->display_name ?? $a->name), 'postable' => $a->postable, 'active' => $a->active])->values()->all();
    }
}
