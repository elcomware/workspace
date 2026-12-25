import type { FinanceSummary } from '../../lib/finance-summary';
import type { Formatter } from '@/lib/format';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';

export const percent = (formatter: Formatter, n: number | null, suffix = '%') =>
    n === null
        ? '—'
        : suffix === '%'
          ? formatter.percent(n / 100, 2)
          : formatter.number(n, 2) + suffix;
export const shortMoney = (formatter: Formatter, n: number) =>
    formatter.number(n);
export const classes = (n: number) => (n < 0 ? 'fin-negative' : '');
export const lineMoney = (formatter: Formatter, n: number) =>
    n < 0 ? '(' + shortMoney(formatter, -n) + ')' : shortMoney(formatter, n);
export type Line = [string, number, boolean?];

export function lines(s: FinanceSummary) {
    const m = s.movement,
        c = s.closing;
    const balanceLines: Line[] = [
        ['Cash and bank', s.positiveCash],
        ['Trade receivables', s.receivable],
        ...(s.providerClearing
            ? [['Funds with payment providers', s.providerClearing] as Line]
            : []),
        ['Inventory', c.stock],
        ['Current assets', s.currentAssets, true],
        ['Equipment at cost', c.equipment],
        ['Accumulated depreciation', -c.depreciation],
        ['Net equipment', s.fixed, true],
        ['Total assets', s.assets, true],
    ];
    const funds: Line[] = [
        ['Suppliers', c.vendor],
        ['Equipment payable', c.equipmentVendor],
        ['Net salaries payable', c.wages],
        ['Payroll deductions and provisions', c.provisions],
        ['Short-term loans', c.shortLoan],
        ['Cash shortfall', s.overdraft],
        ['Customer advances', s.advances],
        ['Current liabilities', s.currentLiabilities, true],
        ['Long-term loans', c.longLoan],
        ['Total liabilities', s.liabilities, true],
        ['Contributed capital', c.capital],
        ['Accumulated earnings', s.retained],
        ['Distributions', -c.drawings],
        ['Total equity', s.equity, true],
        ['Liabilities and equity', s.liabilities + s.equity, true],
    ];
    const revenue: Line[] = [
        ['Operating revenue', s.revenue],
        ['Direct delivery costs', -m.direct],
        ['Gross profit', s.gross, true],
        ['Staff costs', -m.payroll],
        ['Operating expenses', -m.overhead],
        ['Depreciation', -m.wear],
        ['Operating profit', s.operating, true],
        ['Interest expense', -m.interest],
        ['Profit before tax', s.operating - m.interest, true],
        ['Income tax expense', -m.tax],
        ['Net profit', s.profit, true],
    ];
    const cash: Line[] = [
        ['Opening cash', s.openingCash, true],
        ['Cash in', s.inflow],
        ['Cash out', -s.outflow],
        ['Net movement', m.cash, true],
        ['Closing cash', s.cash, true],
    ];
    const activities: Line[] = [
        ['Operations', s.flow.Operations],
        ['Investing', s.flow.Investing],
        ['Financing', s.flow.Financing],
        ['Net movement', m.cash, true],
    ];

    return { balance: balanceLines, funds, revenue, cash, activities };
}

export function Statement({ title, items }: { title: string; items: Line[] }) {
    const formatter = useFormat();
    const { t } = useT();
    return (
        <section className="suite-card fin-statement">
            <div className="suite-head">
                <h3>{title}</h3>
                <small>FCFA</small>
            </div>
            <dl>
                {items.map(([label, n, total]) => (
                    <div className={total ? 'fin-total' : ''} key={label}>
                        <dt>{t(label)}</dt>
                        <dd className={classes(n)}>
                            {lineMoney(formatter, n)}
                        </dd>
                    </div>
                ))}
            </dl>
        </section>
    );
}
