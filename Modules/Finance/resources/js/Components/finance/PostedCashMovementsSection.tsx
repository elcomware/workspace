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
import {
    CurrencyReportNotice,
    type CurrencyReportIssue,
} from './CurrencyReportNotice';
import '@Modules/Finance/resources/css/income-statement.css';

type Amounts = {
    inflow: string;
    outflow: string;
    net: string;
    entries: number;
};
type Account = Amounts & {
    id: number;
    code: string;
    name: string;
    active: boolean;
};
type Report = {
    xlsxAvailable?: boolean;
    entityId: number;
    currency: string;
    from: string;
    through: string;
    total: Amounts;
    breakdown: Record<'simple' | 'internal' | 'unresolved', Amounts>;
    accounts: Account[];
};
type Result = { key: string } & (
    | { state: 'ready'; report: Report }
    | { state: 'currency'; issue: CurrencyReportIssue }
    | { state: 'range' | 'access' | 'unavailable' | 'calendar' }
);
type Row = Amounts & { key: string | number; label: ReactNode };
const columns = ['inflow', 'outflow', 'net', 'entries'] as const;

function MovementTable({
    title,
    firstColumn,
    rows,
}: {
    title: string;
    firstColumn: string;
    rows: Row[];
}) {
    const f = useFormat();
    const { t } = useT();
    const labels = {
        inflow: t('Gross inflow'),
        outflow: t('Gross outflow'),
        net: t('Net movement'),
        entries: t('Posted entries'),
    };
    return (
        <table
            role="table"
            aria-label={title}
            className="income-statement-table"
        >
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">
                        {firstColumn}
                    </th>
                    {columns.map((key) => (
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
                        data-total={row.key === 'total' || undefined}
                    >
                        <th role="rowheader" scope="row">
                            {row.label}
                        </th>
                        {columns.map((key) => (
                            <td role="cell" key={key}>
                                <span
                                    className="income-statement-phone-label"
                                    aria-hidden="true"
                                >
                                    {labels[key]}
                                </span>
                                <span>
                                    {key === 'entries'
                                        ? f.number(row.entries)
                                        : f.decimal(row[key])}
                                </span>
                            </td>
                        ))}
                    </tr>
                ))}
            </tbody>
        </table>
    );
}

function dateInput(value: string): string {
    if (!/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/.test(value) || value < '0002-01-01')
        return '';
    const date = new Date(value + 'T12:00:00Z');
    return Number.isFinite(date.getTime()) &&
        date.toISOString().slice(0, 10) === value
        ? value
        : '';
}

export function PostedCashMovementsSection({
    base,
    entity,
    today,
}: {
    base: string;
    entity: { id: number; name: string };
    today: string;
}) {
    const f = useFormat();
    const { t } = useT();
    const { url } = usePage();
    const active = new URLSearchParams(url.split('?')[1] ?? '');
    const requestedFrom = active.get('from') ?? '';
    const requestedTo = active.get('to') ?? '';
    const query = new URLSearchParams({ entity: String(entity.id) });
    if (requestedFrom) query.set('from', requestedFrom);
    if (requestedTo) query.set('to', requestedTo);
    const endpoint = base + '/reports/cash-movements?' + query;
    const [attempt, retry] = useState(0);
    const [result, setResult] = useState<Result>();
    const [formError, setFormError] = useState(false);
    const key = endpoint + '#' + attempt;

    useEffect(() => {
        const abort = new AbortController();
        void (async () => {
            try {
                const response = await fetch(endpoint, {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                    signal: abort.signal,
                });
                if (abort.signal.aborted) return;
                if (response.status === 409) {
                    const body: { reportIssue?: CurrencyReportIssue } =
                        await response.json();
                    if (abort.signal.aborted) return;
                    const issue = body.reportIssue;
                    setResult(
                        issue?.code === 'posted_currency_mismatch' &&
                            issue.entityId === entity.id
                            ? { key, state: 'currency', issue }
                            : { key, state: 'unavailable' },
                    );
                    return;
                }
                if (!response.ok) {
                    const body: { reportIssue?: CurrencyReportIssue } | null =
                        response.status === 422 ? await response.json() : null;
                    if (abort.signal.aborted) return;
                    setResult({
                        key,
                        state:
                            body?.reportIssue?.code ===
                                'accounting_year_not_recorded' &&
                            body.reportIssue.entityId === entity.id
                                ? 'calendar'
                                : [401, 403, 404].includes(response.status)
                                  ? 'access'
                                  : response.status === 422
                                    ? 'range'
                                    : 'unavailable',
                    });
                    return;
                }
                const report: Report = await response.json();
                if (abort.signal.aborted) return;
                setResult(
                    report.entityId === entity.id &&
                        report.total &&
                        report.breakdown &&
                        Array.isArray(report.accounts)
                        ? { key, state: 'ready', report }
                        : { key, state: 'unavailable' },
                );
            } catch {
                if (!abort.signal.aborted)
                    setResult({ key, state: 'unavailable' });
            }
        })();
        return () => abort.abort();
    }, [endpoint, entity.id, key]);

    const current = result?.key === key ? result : undefined;
    const report = current?.state === 'ready' ? current.report : undefined;
    const from = report?.from ?? dateInput(requestedFrom);
    const to = report?.through ?? dateInput(requestedTo);
    const stay = (params: { from?: string; to?: string }) =>
        router.replace({
            url: financeUrl(base, entity.id, 'reports', {
                view: 'cash-flow',
                ...params,
            }),
            preserveScroll: true,
            preserveState: true,
        });
    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const start = dateInput(field(data, 'from'));
        const end = dateInput(field(data, 'to'));
        if (!start || !end || start > end || end > today) {
            setFormError(true);
            return;
        }
        setFormError(false);
        if (start === requestedFrom && end === requestedTo)
            retry((value) => value + 1);
        else stay({ from: start, to: end });
    };
    const csv = report
        ? base +
          '/export/cash-movements?' +
          new URLSearchParams({
              entity: String(entity.id),
              from: report.from,
              to: report.through,
          })
        : '';
    const xlsx = report?.xlsxAvailable
        ? base +
          '/export/cash-movements.xlsx?' +
          new URLSearchParams({
              entity: String(report.entityId),
              from: report.from,
              to: report.through,
          })
        : undefined;
    const groups: Row[] = report
        ? [
              {
                  key: 'total',
                  label: t('All tracked cash movements'),
                  ...report.total,
              },
              {
                  key: 'simple',
                  label: t('Simple movements with non-cash accounts'),
                  ...report.breakdown.simple,
              },
              {
                  key: 'internal',
                  label: t('Internal cash transfers'),
                  ...report.breakdown.internal,
              },
              {
                  key: 'unresolved',
                  label: t('Unresolved movements'),
                  ...report.breakdown.unresolved,
              },
          ]
        : [];
    const title = t('Posted cash movements');

    return (
        <div
            className="income-statement"
            aria-busy={!current}
            data-finance-print-report={report ? '' : undefined}
        >
            {report && (
                <ManagementReportPrintHeader
                    title={title}
                    context={t(
                        'Posted cash accounts only. Not a statutory cash-flow statement.',
                    )}
                    entity={entity.name}
                    currency={report.currency}
                    period={{
                        label: t('Reporting period'),
                        value: t(':from to :to', {
                            from: f.date(report.from),
                            to: f.date(report.through),
                        }),
                    }}
                />
            )}
            <Panel
                className="finance-report-controls"
                title={
                    <span className="income-statement-title">
                        {title}
                        <HelpTip
                            label={t('About posted cash movements')}
                            ariaLabel={t('About posted cash movements')}
                        >
                            {t(
                                'Gross totals include transfers. Classification is not included.',
                            )}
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
                description={t('Cash accounts only')}
                actions={
                    report && <ManagementReportActions csv={csv} xlsx={xlsx} />
                }
            >
                {current?.state !== 'access' && (
                    <form
                        className="income-statement-period"
                        onSubmit={submit}
                        key={from + '|' + to}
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
                                defaultValue={from}
                                disabled={!current}
                                required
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
                                defaultValue={to}
                                disabled={!current}
                                required
                            />
                        </div>
                        <Button type="submit" disabled={!current}>
                            {t('Apply period')}
                        </Button>
                        {(requestedFrom || requestedTo) && (
                            <Button
                                variant="ghost"
                                onClick={() => {
                                    setFormError(false);
                                    stay({});
                                }}
                            >
                                {t('Fiscal year to date')}
                            </Button>
                        )}
                    </form>
                )}
                {(formError || current?.state === 'range') && (
                    <p role="alert" className="fw-notice" data-tone="bad">
                        {t(
                            'Choose valid dates with the start on or before the end, and no future dates.',
                        )}
                    </p>
                )}
                {current?.state === 'calendar' && (
                    <p role="alert" className="fw-notice" data-tone="bad">
                        {t(
                            'No accounting year is recorded for this date. Choose a start date to run the report.',
                        )}
                    </p>
                )}
                {!current && (
                    <p role="status" className="fw-empty">
                        {t('Loading posted cash movements…')}
                    </p>
                )}
                {current?.state === 'access' && (
                    <p role="alert">
                        {t(
                            'You cannot view posted cash movements for this entity.',
                        )}
                    </p>
                )}
                {current?.state === 'unavailable' && (
                    <div className="income-statement-period">
                        <p role="alert">
                            {t('Posted cash movements could not load.')}
                        </p>
                        <Button onClick={() => retry((value) => value + 1)}>
                            {t('Try again')}
                        </Button>
                    </div>
                )}
            </Panel>
            {current?.state === 'currency' && (
                <CurrencyReportNotice
                    issue={current.issue}
                    base={base}
                    entity={entity}
                />
            )}
            {report && (
                <>
                    <Panel
                        title={t('Movement breakdown')}
                        description={
                            report.currency +
                            ' · ' +
                            t(':from to :to', {
                                from: f.date(report.from),
                                to: f.date(report.through),
                            })
                        }
                    >
                        {report.total.entries === 0 ? (
                            <p className="fw-empty">
                                {t(
                                    'No posted cash movements were found for this period.',
                                )}
                            </p>
                        ) : (
                            <MovementTable
                                title={t('Movement breakdown')}
                                firstColumn={t('Movement')}
                                rows={groups}
                            />
                        )}
                    </Panel>
                    <Panel title={t('Tracked cash accounts')}>
                        {report.accounts.length === 0 ? (
                            <p className="fw-empty">
                                {t(
                                    'No cash accounts are identified for this entity.',
                                )}
                            </p>
                        ) : (
                            <MovementTable
                                title={t('Tracked cash accounts')}
                                firstColumn={t('Account')}
                                rows={report.accounts.map((account) => ({
                                    ...account,
                                    key: account.id,
                                    label: (
                                        <>
                                            <Link
                                                href={financeUrl(
                                                    base,
                                                    entity.id,
                                                    'ledger',
                                                    {
                                                        account: account.id,
                                                        from: report.from,
                                                        to: report.through,
                                                    },
                                                )}
                                            >
                                                {account.code} · {account.name}
                                            </Link>
                                            {!account.active && (
                                                <small>
                                                    {' '}
                                                    · {t('Inactive')}
                                                </small>
                                            )}
                                        </>
                                    ),
                                }))}
                            />
                        )}
                    </Panel>
                </>
            )}
        </div>
    );
}
