import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import { Button } from '@/components/design-system/Button';
import { DateField } from '@/components/design-system/DateField';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { field } from '@/lib/form';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import {
    CurrencyReportNotice,
    type CurrencyReportIssue,
} from './CurrencyReportNotice';
import { financeUrl } from './books';
import {
    ManagementReportActions,
    ManagementReportPrintHeader,
} from './ManagementReportPrint';
import '@Modules/Finance/resources/css/income-statement.css';
import '@Modules/Finance/resources/css/management-balance-sheet.css';

type Amounts = { current: string; prior: string; variance: string };
type LedgerLink = {
    section: 'ledger';
    entity: number;
    account: number;
    from: string;
    to: string;
};
type LedgerLinks = { current: LedgerLink; prior: LedgerLink };
type PositionAccount = Amounts & {
    key: string;
    id: number | null;
    code: string | null;
    name: string | null;
    accountClass: number | null;
    category: string | null;
    active: boolean | null;
    ledger: LedgerLinks | null;
};
type Group =
    | 'assets'
    | 'liabilities'
    | 'equity'
    | 'untransferredResult'
    | 'unclassified';
type Position = {
    xlsxAvailable?: boolean;
    entity: { id: number; name: string; currency: string };
    asAt: string;
    priorAsAt: string;
    groups: Record<Group, PositionAccount[]>;
    totals: Record<
        Group | 'totalEquity' | 'liabilitiesAndEquity' | 'difference',
        Amounts
    >;
    balanced: { current: boolean; prior: boolean };
    warnings: { key: 'unclassified_accounts'; count: number }[];
};
type RequestResult = { key: string } & (
    | { state: 'ready'; position: Position }
    | {
          state: 'currency';
          issue: Extract<
              CurrencyReportIssue,
              { code: 'posted_currency_mismatch' }
          >;
      }
    | { state: 'access' | 'date' | 'unavailable' }
);
type Row = Amounts & {
    key: string | number;
    label: ReactNode;
    account?: string;
    ledger?: LedgerLinks | null;
    total?: boolean;
};
const columns = ['current', 'prior', 'variance'] as const;
const dateInput = (value: string) => {
    if (
        !/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/.test(value) ||
        value.startsWith('0000-')
    )
        return '';
    const date = new Date(value + 'T12:00:00Z');
    return Number.isFinite(date.getTime()) &&
        date.toISOString().slice(0, 10) === value
        ? value
        : '';
};

function PositionTable({
    title,
    rows,
    base,
    empty,
}: {
    title: string;
    rows: Row[];
    base: string;
    empty?: string;
}) {
    const f = useFormat();
    const { t } = useT();
    const labels = {
        current: t('Selected date'),
        prior: t('Prior-year date'),
        variance: t('Change'),
    };
    if (!rows.length) return <p className="fw-empty">{empty}</p>;
    return (
        <table
            className="income-statement-table"
            role="table"
            aria-label={title}
        >
            <thead role="rowgroup">
                <tr role="row">
                    <th scope="col" role="columnheader">
                        {t('Account or total')}
                    </th>
                    {columns.map((key) => (
                        <th key={key} scope="col" role="columnheader">
                            {labels[key]}
                        </th>
                    ))}
                </tr>
            </thead>
            <tbody role="rowgroup">
                {rows.map((row) => (
                    <tr
                        key={row.key}
                        role="row"
                        data-total={row.total || undefined}
                    >
                        <th scope="row" role="rowheader">
                            {row.label}
                        </th>
                        {columns.map((key) => {
                            const number = f.decimal(
                                row[key],
                                key === 'variance',
                            );
                            const ledger =
                                key === 'variance' ? null : row.ledger?.[key];
                            return (
                                <td key={key} role="cell">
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
                                                    amount: number,
                                                },
                                            )}
                                        >
                                            {number}
                                        </Link>
                                    ) : (
                                        <span>{number}</span>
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

export function ManagementBalanceSheetSection({
    base,
    entity,
    today,
}: {
    base: string;
    entity: { id: number; name: string };
    today: string;
}) {
    const f = useFormat();
    const { t, tc } = useT();
    const { url } = usePage();
    const selected =
        new URLSearchParams(url.split('?')[1] ?? '').get('as_at') ?? '';
    const query = new URLSearchParams({ entity: String(entity.id) });
    if (selected) query.set('as_at', selected);
    const endpoint = base + '/reports/balance-sheet?' + query;
    const [attempt, retry] = useState(0);
    const [response, setResponse] = useState<RequestResult>();
    const [formError, setFormError] = useState(false);
    const requestKey = endpoint + '#' + attempt;

    useEffect(() => {
        const stop = new AbortController();
        void (async () => {
            try {
                const res = await fetch(endpoint, {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                    signal: stop.signal,
                });
                if (stop.signal.aborted) return;
                if (res.status === 409) {
                    const parsed = (await res.json()) as {
                        reportIssue?: CurrencyReportIssue;
                    };
                    if (stop.signal.aborted) return;
                    const issue = parsed.reportIssue;
                    setResponse(
                        issue?.code === 'posted_currency_mismatch' &&
                            issue.entityId === entity.id
                            ? { key: requestKey, state: 'currency', issue }
                            : { key: requestKey, state: 'unavailable' },
                    );
                    return;
                }
                if (!res.ok) {
                    setResponse({
                        key: requestKey,
                        state: [401, 403, 404].includes(res.status)
                            ? 'access'
                            : res.status === 422
                              ? 'date'
                              : 'unavailable',
                    });
                    return;
                }
                const position = (await res.json()) as Position;
                if (stop.signal.aborted) return;
                setResponse(
                    position.entity?.id === entity.id &&
                        typeof position.asAt === 'string' &&
                        typeof position.priorAsAt === 'string' &&
                        position.totals &&
                        position.groups &&
                        position.balanced &&
                        Array.isArray(position.warnings)
                        ? { key: requestKey, state: 'ready', position }
                        : { key: requestKey, state: 'unavailable' },
                );
            } catch {
                if (!stop.signal.aborted)
                    setResponse({ key: requestKey, state: 'unavailable' });
            }
        })();
        return () => stop.abort();
    }, [endpoint, entity.id, requestKey]);

    const result = response?.key === requestKey ? response : null;
    const position = result?.state === 'ready' ? result.position : null;
    const issue = result?.state === 'currency' ? result.issue : null;
    const asAt = position?.asAt ?? dateInput(selected || issue?.through || '');
    const navigate = (value?: string) =>
        router.replace({
            url: financeUrl(base, entity.id, 'reports', {
                view: 'balance',
                as_at: value,
            }),
            preserveScroll: true,
            preserveState: true,
        });
    const submit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const value = field(new FormData(event.currentTarget), 'as_at');
        if (!dateInput(value) || value > today) {
            setFormError(true);
            return;
        }
        setFormError(false);
        if (value === selected) retry((n) => n + 1);
        else navigate(value);
    };
    const unknown = position?.warnings.find(
        (warning) => warning.key === 'unclassified_accounts',
    );
    const groupLabels: [Group, string][] = [
        ['assets', t('Assets')],
        ['liabilities', t('Liabilities')],
        ['equity', t('Recorded equity')],
        ['untransferredResult', t('Result not yet transferred')],
        ['unclassified', t('Unclassified accounts')],
    ];
    const summaryKeys: [keyof Position['totals'], string][] = [
        ['assets', t('Assets')],
        ['liabilities', t('Liabilities')],
        ['equity', t('Recorded equity')],
        ['untransferredResult', t('Result not yet transferred')],
        ['totalEquity', t('Total equity')],
        ['liabilitiesAndEquity', t('Liabilities and equity')],
        ['difference', t('Difference: assets less liabilities and equity')],
        ...(unknown
            ? [
                  ['unclassified', t('Unclassified balances (excluded)')] as [
                      Group,
                      string,
                  ],
              ]
            : []),
    ];
    const csv = position
        ? base +
          '/export/balance-sheet?' +
          new URLSearchParams({
              entity: String(entity.id),
              as_at: position.asAt,
          })
        : '';

    const xlsx = position?.xlsxAvailable
        ? base +
          '/export/balance-sheet.xlsx?' +
          new URLSearchParams({
              entity: String(entity.id),
              as_at: position.asAt,
          })
        : undefined;

    return (
        <div
            className="income-statement management-balance-sheet"
            aria-busy={!result}
            data-finance-print-report={position ? '' : undefined}
        >
            {position && (
                <ManagementReportPrintHeader
                    title={t('Management balance sheet')}
                    context={t('Posted books only. Not a statutory statement.')}
                    entity={position.entity.name}
                    currency={position.entity.currency}
                    period={{
                        label: t('Selected date'),
                        value: f.date(position.asAt),
                    }}
                    comparison={{
                        label: t('Prior-year date'),
                        value: f.date(position.priorAsAt),
                    }}
                />
            )}
            <Panel
                className="finance-report-controls"
                title={
                    <span className="income-statement-title">
                        {t('Management balance sheet')}
                        <HelpTip label={t('About the balance sheet')}>
                            {t('Posted entries only. For management use.')}{' '}
                            {xlsx &&
                                t(
                                    'Amounts are stored as text to preserve all decimal places.',
                                )}
                        </HelpTip>
                    </span>
                }
                actions={
                    position && (
                        <ManagementReportActions csv={csv} xlsx={xlsx} />
                    )
                }
            >
                {result?.state !== 'access' && (
                    <form
                        className="income-statement-period"
                        key={asAt}
                        onSubmit={submit}
                        onChange={() => setFormError(false)}
                    >
                        <DateField
                            name="as_at"
                            label={t('As at')}
                            defaultValue={asAt}
                            required
                            disabled={!result}
                        />
                        <Button type="submit" disabled={!result}>
                            {t('Apply date')}
                        </Button>
                        {!!selected && (
                            <Button
                                variant="ghost"
                                onClick={() => {
                                    setFormError(false);
                                    navigate();
                                }}
                            >
                                {t('Today')}
                            </Button>
                        )}
                    </form>
                )}
                {(formError || result?.state === 'date') && (
                    <p role="alert" className="fw-notice" data-tone="bad">
                        {t(
                            'Choose a valid balance sheet date no later than today.',
                        )}
                    </p>
                )}
                {!result && (
                    <p role="status" className="fw-empty">
                        {t('Loading the balance sheet…')}
                    </p>
                )}
                {result?.state === 'access' && (
                    <p role="alert" className="fw-notice" data-tone="bad">
                        {t(
                            'You cannot view the balance sheet for this entity.',
                        )}
                    </p>
                )}
                {result?.state === 'unavailable' && (
                    <div className="income-statement-period">
                        <p role="alert">
                            {t('The balance sheet could not load.')}
                        </p>
                        <Button onClick={() => retry((n) => n + 1)}>
                            {t('Try again')}
                        </Button>
                    </div>
                )}
                {position && (
                    <dl className="income-statement-period-facts">
                        <div>
                            <dt>{t('Selected date')}</dt>
                            <dd>
                                {f.date(position.asAt)}{' '}
                                <span
                                    className="fw-chip"
                                    data-tone={
                                        position.balanced.current
                                            ? 'good'
                                            : 'warn'
                                    }
                                >
                                    {t(
                                        position.balanced.current
                                            ? 'Balanced'
                                            : 'Needs review',
                                    )}
                                </span>
                            </dd>
                        </div>
                        <div>
                            <dt>{t('Prior-year date')}</dt>
                            <dd>
                                {f.date(position.priorAsAt)}{' '}
                                <span
                                    className="fw-chip"
                                    data-tone={
                                        position.balanced.prior
                                            ? 'good'
                                            : 'warn'
                                    }
                                >
                                    {t(
                                        position.balanced.prior
                                            ? 'Balanced'
                                            : 'Needs review',
                                    )}
                                </span>
                            </dd>
                        </div>
                        <div>
                            <dt>{t('Currency')}</dt>
                            <dd>{position.entity.currency}</dd>
                        </div>
                    </dl>
                )}
            </Panel>
            {issue && (
                <CurrencyReportNotice
                    issue={issue}
                    base={base}
                    entity={entity}
                />
            )}
            {position && (
                <>
                    {unknown && (
                        <p className="fw-notice" data-tone="warn" role="status">
                            {tc(
                                ':count account is unclassified. Its balance is listed separately and excluded from classified totals.|:count accounts are unclassified. Their balances are listed separately and excluded from classified totals.',
                                unknown.count,
                            )}
                        </p>
                    )}
                    {!position.balanced.current || !position.balanced.prior ? (
                        <p className="fw-notice" data-tone="warn">
                            {t(
                                'Review the difference and unclassified accounts before relying on this comparison.',
                            )}
                        </p>
                    ) : null}
                    <Panel title={t('Position comparison')}>
                        <PositionTable
                            title={t('Position comparison')}
                            base={base}
                            rows={summaryKeys.map(([key, label]) => ({
                                ...position.totals[key],
                                key,
                                label,
                                total: [
                                    'totalEquity',
                                    'liabilitiesAndEquity',
                                    'difference',
                                ].includes(key),
                            }))}
                        />
                    </Panel>
                    {groupLabels.map(([key, label]) =>
                        key === 'unclassified' &&
                        position.groups[key].length === 0 ? null : (
                            <Panel key={key} title={label}>
                                <PositionTable
                                    title={label}
                                    base={base}
                                    empty={t(
                                        'No posted balances at either date.',
                                    )}
                                    rows={position.groups[key].map((row) => ({
                                        ...row,
                                        label:
                                            row.name && row.code ? (
                                                <>
                                                    <small>{row.code}</small>{' '}
                                                    {row.name}
                                                    {row.active === false && (
                                                        <>
                                                            {' '}
                                                            ·{' '}
                                                            <small>
                                                                {t('Inactive')}
                                                            </small>
                                                        </>
                                                    )}
                                                </>
                                            ) : (
                                                t('Account unavailable')
                                            ),
                                        account:
                                            row.name && row.code
                                                ? row.code + ' ' + row.name
                                                : undefined,
                                    }))}
                                />
                            </Panel>
                        ),
                    )}
                </>
            )}
        </div>
    );
}
