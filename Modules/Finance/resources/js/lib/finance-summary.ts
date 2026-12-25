// Port of the prototype's financeSummary (scripts/finance.mjs). The server
// sends the posting rows (invoices, receipts, payroll, journal entries); this
// folds them into statements, ratios and project returns for a period.

export type Posting = {
    id: string;
    date: string;
    kind: string;
    reference: string;
    memo: string;
    project: string;
    by: string;
    debit: string;
    credit: string;
    amount: number;
    flow: string;
    estimated: boolean;
    invoiceId: string;
    entryId: number | null;
    reverses: number | null;
    reversed: boolean;
};

export type FinanceProject = {
    id: string;
    name: string;
    client: string;
};

const KEYS = [
    'cash',
    'receivable',
    'provider_clearing',
    'stock',
    'equipment',
    'depreciation',
    'vendor',
    'equipmentVendor',
    'wages',
    'provisions',
    'shortLoan',
    'longLoan',
    'capital',
    'drawings',
    'sales',
    'vat_collected',
    'direct',
    'overhead',
    'payroll',
    'wear',
    'interest',
    'tax',
] as const;
type Key = (typeof KEYS)[number];
type Ledger = Record<Key, number>;

const creditNormal = new Set<string>([
    'depreciation',
    'vendor',
    'equipmentVendor',
    'wages',
    'provisions',
    'shortLoan',
    'longLoan',
    'capital',
    'sales',
    'vat_collected',
]);
const total = <T>(list: T[], fn: (r: T) => number) =>
    list.reduce((n, r) => n + fn(r), 0);
const ratio = (n: number, d: number, scale = 1) =>
    d > 0 ? (n / d) * scale : null;
const empty = (): Ledger =>
    Object.fromEntries(KEYS.map((key) => [key, 0])) as Ledger;
const income = (a: Ledger) =>
    a.sales - a.direct - a.payroll - a.overhead - a.wear - a.tax - a.interest;
const flows = ['Operations', 'Investing', 'Financing'] as const;

export function financeSummary(
    rows: Posting[],
    projectList: FinanceProject[],
    from = '',
    to = new Date().toISOString().slice(0, 10),
) {
    const all = rows.filter((r) => r.date <= to);
    const period = all.filter((r) => r.date >= from);
    const closing = empty(),
        movement = empty();
    const flow: Record<(typeof flows)[number], number> = {
        Operations: 0,
        Investing: 0,
        Financing: 0,
    };
    const months = new Map<
        string,
        { id: string; inflow: number; outflow: number; close: number }
    >();
    const customerBalances = new Map<
        string,
        { open: number; project: string }
    >();
    const funds = (r: Posting) =>
        (r.debit === 'cash' ? 1 : r.credit === 'cash' ? -1 : 0) * r.amount;
    const projects = new Map(
        projectList.map((p) => [
            p.id,
            {
                id: p.id,
                name: p.name,
                client: p.client,
                revenue: 0,
                collected: 0,
                cost: 0,
                outstanding: 0,
            },
        ]),
    );
    const apply = (ledger: Ledger, r: Posting) => {
        const d = r.debit as Key,
            c = r.credit as Key;

        if (d in ledger) {
            ledger[d] += creditNormal.has(d) ? -r.amount : r.amount;
        }

        if (c in ledger) {
            ledger[c] += creditNormal.has(c) ? r.amount : -r.amount;
        }
    };

    for (const r of all) {
        apply(closing, r);
        const item = projects.get(r.project);

        if (r.invoiceId) {
            const balance = customerBalances.get(r.invoiceId) ?? {
                open: 0,
                project: r.project,
            };
            balance.open += (r.debit === 'receivable' ? 1 : -1) * r.amount;
            customerBalances.set(r.invoiceId, balance);
        }

        if (r.date < from) {
            continue;
        }

        apply(movement, r);
        const net = funds(r);

        if (net && r.flow in flow) {
            flow[r.flow as (typeof flows)[number]] += net;
        }

        if (item) {
            if (r.credit === 'sales') {
                item.revenue += r.amount;
            }

            if (r.credit === 'receivable') {
                item.collected += r.amount;
            }

            item.cost +=
                (r.debit === 'direct' ? 1 : r.credit === 'direct' ? -1 : 0) *
                r.amount;
        }

        const key = r.date.slice(0, 7);
        const month = months.get(key) ?? {
            id: key,
            inflow: 0,
            outflow: 0,
            close: 0,
        };
        month.inflow += Math.max(0, net);
        month.outflow += Math.max(0, -net);
        month.close = closing.cash;
        months.set(key, month);
    }

    const cash = closing.cash,
        positiveCash = Math.max(cash, 0),
        overdraft = Math.max(0, -cash);
    let receivable = 0,
        advances = 0;

    for (const { project, open } of customerBalances.values()) {
        const outstanding = Math.max(0, open);
        receivable += outstanding;
        advances += Math.max(0, -open);
        const item = projects.get(project);

        if (item) {
            item.outstanding += outstanding;
        }
    }

    const providerClearing = closing.provider_clearing;
    const currentAssets =
        positiveCash + receivable + providerClearing + closing.stock;
    const fixed = closing.equipment - closing.depreciation;
    const assets = currentAssets + fixed;
    const currentLiabilities =
        closing.vendor +
        closing.equipmentVendor +
        closing.shortLoan +
        closing.wages +
        closing.provisions +
        closing.vat_collected +
        overdraft +
        advances;
    const liabilities = currentLiabilities + closing.longLoan;
    const equity = closing.capital - closing.drawings + income(closing);
    const debt = closing.shortLoan + closing.longLoan + overdraft;
    const revenue = movement.sales,
        gross = revenue - movement.direct;
    const operating =
        gross - movement.overhead - movement.payroll - movement.wear;
    const profit = income(movement),
        expenses = revenue - profit;
    const working = currentAssets - currentLiabilities;
    const liquidity = ratio(currentAssets, currentLiabilities);
    const projectRows = Array.from(projects.values(), (p) => ({
        ...p,
        profit: p.revenue - p.cost,
        roi: ratio(p.revenue - p.cost, p.cost, 100),
        margin: ratio(p.revenue - p.cost, p.revenue, 100),
    }));
    const ratios = (
        [
            [
                'Liquidity',
                'Current ratio',
                'Current assets ÷ current liabilities',
                liquidity,
                '×',
            ],
            [
                'Liquidity',
                'Quick ratio',
                'Cash and receivables ÷ current liabilities',
                ratio(
                    positiveCash + receivable + providerClearing,
                    currentLiabilities,
                ),
                '×',
            ],
            [
                'Liquidity',
                'Cash ratio',
                'Available cash ÷ current liabilities',
                ratio(positiveCash, currentLiabilities),
                '×',
            ],
            [
                'Liquidity',
                'Cash flow coverage',
                'Operating cash flow ÷ current liabilities',
                ratio(flow.Operations, currentLiabilities),
                '×',
            ],
            [
                'Profitability',
                'Gross margin',
                'Gross profit ÷ revenue',
                ratio(gross, revenue, 100),
                '%',
            ],
            [
                'Profitability',
                'Operating margin',
                'Operating profit ÷ revenue',
                ratio(operating, revenue, 100),
                '%',
            ],
            [
                'Profitability',
                'Net margin',
                'Net profit ÷ revenue',
                ratio(profit, revenue, 100),
                '%',
            ],
            [
                'Profitability',
                'Return on assets',
                'Net profit ÷ closing assets',
                ratio(profit, assets, 100),
                '%',
            ],
            [
                'Profitability',
                'Return on equity',
                'Net profit ÷ closing equity',
                ratio(profit, equity, 100),
                '%',
            ],
            [
                'Solvency',
                'Debt to equity',
                'Borrowings and overdraft ÷ closing equity',
                ratio(debt, equity),
                '×',
            ],
            [
                'Solvency',
                'Liabilities to assets',
                'Total liabilities ÷ closing assets',
                ratio(liabilities, assets, 100),
                '%',
            ],
            [
                'Solvency',
                'Equity ratio',
                'Total equity ÷ closing assets',
                ratio(equity, assets, 100),
                '%',
            ],
            [
                'Solvency',
                'Interest coverage',
                'Operating profit ÷ interest expense',
                ratio(operating, movement.interest),
                '×',
            ],
            [
                'Efficiency',
                'Asset turnover',
                'Revenue ÷ closing assets',
                ratio(revenue, assets),
                '×',
            ],
            [
                'Efficiency',
                'Cost to income',
                'Total expenses ÷ revenue',
                ratio(expenses, revenue, 100),
                '%',
            ],
            [
                'Efficiency',
                'Staff cost share',
                'Staff costs ÷ revenue',
                ratio(movement.payroll, revenue, 100),
                '%',
            ],
            [
                'Efficiency',
                'Operating cash margin',
                'Operating cash flow ÷ revenue',
                ratio(flow.Operations, revenue, 100),
                '%',
            ],
            [
                'Profitability',
                'Return on capital employed',
                'Operating profit ÷ (assets − current liabilities)',
                ratio(operating, assets - currentLiabilities, 100),
                '%',
            ],
            [
                'Profitability',
                'Pre-tax margin',
                'Profit before income tax ÷ revenue',
                ratio(operating - movement.interest, revenue, 100),
                '%',
            ],
            [
                'Solvency',
                'Debt to assets',
                'Borrowings and overdraft ÷ closing assets',
                ratio(debt, assets, 100),
                '%',
            ],
            [
                'Solvency',
                'Equity multiplier',
                'Closing assets ÷ closing equity',
                ratio(assets, equity),
                '×',
            ],
            [
                'Efficiency',
                'Fixed asset turnover',
                'Revenue ÷ net equipment',
                ratio(revenue, fixed),
                '×',
            ],
            [
                'Efficiency',
                'Working capital turnover',
                'Revenue ÷ closing working capital',
                ratio(revenue, working),
                '×',
            ],
            [
                'Liquidity',
                'Operating cash to debt',
                'Operating cash flow ÷ borrowings and overdraft',
                ratio(flow.Operations, debt, 100),
                '%',
            ],
        ] as [string, string, string, number | null, string][]
    ).map(([group, id, formula, value, unit]) => ({
        group,
        id,
        formula,
        value,
        unit,
    }));

    return {
        cash,
        openingCash: cash - movement.cash,
        liquidity,
        working,
        positiveCash,
        overdraft,
        receivable,
        providerClearing,
        advances,
        currentAssets,
        fixed,
        assets,
        currentLiabilities,
        liabilities,
        equity,
        retained: income(closing),
        debt,
        revenue,
        expenses,
        gross,
        operating,
        profit,
        projectRows,
        ratios,
        closing,
        movement,
        flow,
        inflow: total(period, (r) => Math.max(0, funds(r))),
        outflow: total(period, (r) => Math.max(0, -funds(r))),
        months: [...months.values()],
        ledger: [...period].reverse(),
        estimates: all.filter((r) => r.estimated).length,
    };
}

export type FinanceSummary = ReturnType<typeof financeSummary>;
