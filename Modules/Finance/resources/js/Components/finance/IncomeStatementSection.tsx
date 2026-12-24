import { Link, router, usePage } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { Button } from '@/components/design-system/Button';
import { DateField } from '@/components/design-system/DateField';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { field } from '@/lib/form';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { financeUrl } from './books';
import {
    ManagementReportActions,
    ManagementReportPrintHeader,
} from './ManagementReportPrint';
import '@Modules/Finance/resources/css/income-statement.css';

type Period = { from: string; to: string };
type Amounts = { current: string; prior: string; variance: string };
type LedgerScope = Period & {
    section: 'ledger';
    entity: number;
    account: number;
};
type Line = Amounts & {
    id: number;
    code: string;
    name: string;
    ledger: { current: LedgerScope; prior: LedgerScope };
};
type Statement = {
    xlsxAvailable?: boolean;
    entity: { id: number; name: string; currency: string };
    period: Period;
    prior: Period;
    groups: Record<'income' | 'expenses' | 'unclassified', Line[]>;
    totals: Record<'income' | 'expenses' | 'unclassified' | 'result', Amounts>;
    warnings: { key: 'unclassified_accounts'; count: number }[];
};
type Failure = 'access' | 'currency' | 'range' | 'unavailable' | 'calendar';
type Result = { key: string } & (
    | { statement: Statement; failure?: never }
    | { statement?: never; failure: Failure }
);
type DisplayLine = Amounts & {
    key: string | number;
    label: ReactNode;
    ledger?: Line['ledger'];
    account?: string;
    total?: boolean;
};

const calendarInput = (value: string) =>
    /^\d{4}-\d{2}-\d{2}$/.test(value) ? value : '';
const amountKeys = ['current', 'prior', 'variance'] as const;

function StatementTable({
    title,
    rows,
    base,
    empty,
}: {
    title: string;
    rows: DisplayLine[];
    base: string;
    empty?: string;
}) {
    const f = useFormat();
    const { t } = useT();
    const labels = {
        current: t('Current period'),
        prior: t('Prior period'),
        variance: t('Change'),
    };
    if (!rows.length) return <p className="fw-empty">{empty}</p>;
    return (
        <table
            className="income-statement-table"
            aria-label={title}
            role="table"
        >
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">
                        {t('Account or total')}
                    </th>
                    {amountKeys.map((key) => (
                        <th scope="col" role="columnheader" key={key}>
                            {labels[key]}
                        </th>
                    ))}
                </tr>
            </thead>
            <tbody role="rowgroup">
                {rows.map((row) => (
                    <tr
                        role="row"
                        key={row.key}
                        data-total={row.total || undefined}
                    >
                        <th scope="row" role="rowheader">
                            {row.label}
                        </th>
                        {amountKeys.map((key) => {
                            const amount = f.decimal(
                                row[key],
                                key === 'variance',
                            );
                            const ledger =
                                key === 'variance' ? null : row.ledger?.[key];
                            return (
                                <td role="cell" key={key}>
                                    <span
                                        className="income-statement-phone-label"
                                        aria-hidden="true"
                                    >
                                        {labels[key]}
                                    </span>
                                    {ledger ? (
                                        <Link
                                            href={financeUrl(
                                                base,
                                                ledger.entity,
                                                ledger.section,
                                                {
                                                    account: ledger.account,
                                                    from: ledger.from,
                                                    to: ledger.to,
                                                },
                                            )}
                                            aria-label={t(
                                                'Open ledger for :account · :period · :amount',
                                                {
                                                    account:
                                                        row.account ??
                                                        String(ledger.account),
                                                    period: labels[key],
                                                    amount,
                                                },
                                            )}
                                        >
                                            {amount}
                                        </Link>
                                    ) : (
                                        <span>{amount}</span>
                                    )}
                                </td>
                            );
                        })}
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

export function IncomeStatementSection({
    base,
    entityId,
    today,
}: {
    base: string;
    entityId: number;
    today: string;
}) {
    const f = useFormat();
    const { t, tc } = useT();
    const { url } = usePage();
    const pageQuery = new URLSearchParams(url.split('?')[1] ?? '');
    const requestedFrom = pageQuery.get('from') ?? '';
    const requestedTo = pageQuery.get('to') ?? '';
    const request = new URLSearchParams({ entity: String(entityId) });
    if (requestedFrom) request.set('from', requestedFrom);
    if (requestedTo) request.set('to', requestedTo);
    const endpoint = base + '/reports/profit-and-loss?' + request.toString();
    const [attempt, retry] = useState(0);
    const [result, setResult] = useState<Result>();
    const [formError, setFormError] = useState(false);
    const requestKey = endpoint + '#' + attempt;

    useEffect(() => {
        const stop = new AbortController();
        void (async () => {
            try {
                const response = await fetch(endpoint, {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                    signal: stop.signal,
                });
                if (stop.signal.aborted) return;
                if (!response.ok) {
                    let failure: Failure = 'unavailable';
                    if ([401, 403, 404].includes(response.status)) {
                        failure = 'access';
                    } else if (response.status === 422) {
                        const validation = (await response.json()) as {
                            errors?: Record<string, unknown>;
                            reportIssue?: { code?: string; entityId?: number };
                        };
                        failure =
                            validation.reportIssue?.code ===
                                'accounting_year_not_recorded' &&
                            validation.reportIssue.entityId === entityId
                                ? 'calendar'
                                : validation.errors?.currency
                                  ? 'currency'
                                  : 'range';
                    }
                    if (!stop.signal.aborted)
                        setResult({ key: requestKey, failure });
                    return;
                }
                const statement = (await response.json()) as Statement;
                if (stop.signal.aborted) return;
                if (
                    statement.entity?.id !== entityId ||
                    !statement.period ||
                    !statement.prior ||
                    !statement.groups ||
                    !statement.totals ||
                    !Array.isArray(statement.warnings)
                ) {
                    setResult({ key: requestKey, failure: 'unavailable' });
                    return;
                }
                setResult({ key: requestKey, statement });
            } catch {
                if (!stop.signal.aborted)
                    setResult({ key: requestKey, failure: 'unavailable' });
            }
        })();
        return () => stop.abort();
    }, [endpoint, entityId, requestKey]);

    const response = result?.key === requestKey ? result : null;
    const report = response?.statement;
    const failure = response?.failure;
    const currentFrom = report?.period.from ?? calendarInput(requestedFrom);
    const currentTo = report?.period.to ?? calendarInput(requestedTo);
    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const from = field(data, 'from');
        const to = field(data, 'to');
        if (!from || !to || from > to || to > today) {
            setFormError(true);
            return;
        }
        setFormError(false);
        if (from === requestedFrom && to === requestedTo) {
            retry((n) => n + 1);
            return;
        }
        router.replace({
            url: financeUrl(base, entityId, 'reports', {
                view: 'income',
                from,
                to,
            }),
            preserveScroll: true,
            preserveState: true,
        });
    };
    const reset = () => {
        setFormError(false);
        router.replace({
            url: financeUrl(base, entityId, 'reports', { view: 'income' }),
            preserveScroll: true,
            preserveState: true,
        });
    };
    const rangeText = (period: Period) =>
        t(':from to :to', { from: f.date(period.from), to: f.date(period.to) });
    const unclassified = report?.warnings.find(
        (warning) => warning.key === 'unclassified_accounts',
    );
    const totals: DisplayLine[] = report
        ? [
              { key: 'income', label: t('Income'), ...report.totals.income },
              {
                  key: 'expenses',
                  label: t('Expenses'),
                  ...report.totals.expenses,
              },
              ...(unclassified
                  ? [
                        {
                            key: 'unclassified',
                            label: t('Unclassified movement (excluded)'),
                            ...report.totals.unclassified,
                        },
                    ]
                  : []),
              {
                  key: 'result',
                  label: t('Classified result'),
                  total: true,
                  ...report.totals.result,
              },
          ]
        : [];
    const groups = [
        ['income', t('Income accounts')],
        ['expenses', t('Expense accounts')],
        ['unclassified', t('Unclassified accounts')],
    ] as const;
    const csv = report
        ? base +
          '/export/profit-and-loss?' +
          new URLSearchParams({
              entity: String(entityId),
              from: report.period.from,
              to: report.period.to,
          })
        : '';
    const xlsx = report?.xlsxAvailable
        ? base +
          '/export/profit-and-loss.xlsx?' +
          new URLSearchParams({
              entity: String(report.entity.id),
              from: report.period.from,
              to: report.period.to,
          })
        : undefined;
    return (
        <div
            className="income-statement"
            aria-busy={!response}
            data-finance-print-report={report ? '' : undefined}
        >
            {report && (
                <ManagementReportPrintHeader
                    title={t('Management income statement')}
                    context={t('Posted books only. Not a statutory statement.')}
                    entity={report.entity.name}
                    currency={report.entity.currency}
                    period={{
                        label: t('Current period'),
                        value: rangeText(report.period),
                    }}
                    comparison={{
                        label: t('Prior period'),
                        value: rangeText(report.prior),
                    }}
                />
            )}
            <Panel
                className="finance-report-controls"
                title={
                    <span className="income-statement-title">
                        {t('Management income statement')}
                        <HelpTip
                            label={t('About the income statement')}
                            ariaLabel={t('About the income statement')}
                        >
                            {t('Posted entries only. For management use.')}
                            {xlsx && (
                                <>
                                    {' '}
                                    {t(
                                        'Amounts are stored as text to preserve all decimal places.',
                                    )}
                                </>
                            )}
                        </HelpTip>
                    </span>
                }
                actions={
                    report && <ManagementReportActions csv={csv} xlsx={xlsx} />
                }
            >
                {failure !== 'access' && (
                    <form
                        className="income-statement-period"
                        key={currentFrom + '|' + currentTo}
                        onSubmit={submit}
                        onChange={() => setFormError(false)}
                    >
                        <CalendarDays size={16} aria-hidden="true" />
                        <div className="income-date-field">
                            <span>{t('Period start')}</span>
                            <DateField
                                name="from"
                                label={t('Period start')}
                                emptyLabel={t('Select a date')}
                                clearLabel={t('Clear date: :label', {
                                    label: t('Period start'),
                                })}
                                defaultValue={currentFrom}
                                required
                                disabled={!response}
                            />
                        </div>
                        <div className="income-date-field">
                            <span>{t('Period end')}</span>
                            <DateField
                                name="to"
                                label={t('Period end')}
                                emptyLabel={t('Select a date')}
                                clearLabel={t('Clear date: :label', {
                                    label: t('Period end'),
                                })}
                                defaultValue={currentTo}
                                required
                                disabled={!response}
                            />
                        </div>
                        <Button type="submit" disabled={!response}>
                            {t('Apply period')}
                        </Button>
                        {(requestedFrom || requestedTo) && (
                            <Button variant="ghost" onClick={reset}>
                                {t('Fiscal year to date')}
                            </Button>
                        )}
                    </form>
                )}
                {(formError || failure === 'range') && (
                    <p role="alert" className="fw-notice" data-tone="bad">
                        {t(
                            'Choose valid dates with the start on or before the end, and no future dates.',
                        )}
                    </p>
                )}
                {failure === 'calendar' && (
                    <p role="alert" className="fw-notice" data-tone="bad">
                        {t(
                            'No accounting year is recorded for this date. Choose a start date to run the report.',
                        )}
                    </p>
                )}
                {!response && (
                    <p role="status" className="fw-empty">
                        {t('Loading the income statement…')}
                    </p>
                )}
                {failure === 'currency' && (
                    <p role="alert" className="fw-notice" data-tone="bad">
                        {t(
                            'The selected periods include posted amounts in a different currency from this entity. A combined result is not available.',
                        )}
                    </p>
                )}
                {failure === 'access' && (
                    <p role="alert" className="fw-notice" data-tone="bad">
                        {t(
                            'You cannot view the income statement for this entity.',
                        )}
                    </p>
                )}
                {failure === 'unavailable' && (
                    <div className="income-statement-period">
                        <p role="alert">
                            {t('The income statement could not load.')}
                        </p>
                        <Button onClick={() => retry((n) => n + 1)}>
                            {t('Try again')}
                        </Button>
                    </div>
                )}
                {report && (
                    <dl className="income-statement-period-facts">
                        <div>
                            <dt>{t('Current period')}</dt>
                            <dd>{rangeText(report.period)}</dd>
                        </div>
                        <div>
                            <dt>{t('Prior period')}</dt>
                            <dd>{rangeText(report.prior)}</dd>
                        </div>
                        <div>
                            <dt>{t('Currency')}</dt>
                            <dd>{report.entity.currency}</dd>
                        </div>
                    </dl>
                )}
            </Panel>
            {report && (
                <>
                    {unclassified && (
                        <p className="fw-notice" data-tone="warn" role="status">
                            {tc(
                                ':count account is unclassified. Its movements are listed separately and excluded from the result.|:count accounts are unclassified. Their movements are listed separately and excluded from the result.',
                                unclassified.count,
                            )}
                        </p>
                    )}
                    <Panel
                        title={t('Period comparison')}
                        className="income-statement-panel"
                    >
                        <StatementTable
                            title={t('Period comparison')}
                            rows={totals}
                            base={base}
                        />
                    </Panel>
                    {groups.map(([group, title]) =>
                        group === 'unclassified' &&
                        report.groups[group].length === 0 ? null : (
                            <Panel
                                key={group}
                                title={title}
                                className="income-statement-panel"
                            >
                                <StatementTable
                                    title={title}
                                    rows={report.groups[group].map((row) => ({
                                        ...row,
                                        key: row.id,
                                        label: (
                                            <>
                                                <small>{row.code}</small>{' '}
                                                {row.name}
                                            </>
                                        ),
                                        account: row.code + ' ' + row.name,
                                    }))}
                                    base={base}
                                    empty={t(
                                        'No posted movements in either period.',
                                    )}
                                />
                            </Panel>
                        ),
                    )}
                </>
            )}
        </div>
    );
}
