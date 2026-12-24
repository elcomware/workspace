import { CheckCircle2 } from 'lucide-react';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { Bridge } from './posted-cash-bridge';

export function BridgeAmounts({ report }: { report: Bridge }) {
    const { t } = useT();
    const f = useFormat();
    const columns = ['inflow', 'outflow', 'net', 'entries'] as const;
    const labels = {
        inflow: t('Gross inflow'),
        outflow: t('Gross outflow'),
        net: t('Net movement'),
        entries: t('Posted entries'),
    };
    const rows = [
        {
            key: 'total',
            label: t('All tracked cash movements'),
            data: report.period,
        },
        {
            key: 'internal',
            label: t('Internal cash transfers'),
            data: report.internal,
        },
        {
            key: 'unclassified',
            label: t('Unclassified cash movements'),
            data: report.unclassified,
        },
    ];
    const balanceTitle = t('Opening and closing cash');
    return (
        <>
            <Panel
                title={
                    <span className="income-statement-title">
                        {balanceTitle}
                        <HelpTip label={balanceTitle} ariaLabel={balanceTitle}>
                            {t(
                                'Opening includes available postings before the start date, using the cash accounts identified today. Earlier records may be incomplete.',
                            )}
                        </HelpTip>
                    </span>
                }
                description={
                    report.currency +
                    ' · ' +
                    t(':from to :to', {
                        from: f.date(report.from),
                        to: f.date(report.through),
                    })
                }
            >
                <dl className="income-statement-period-facts">
                    <div>
                        <dt>{t('Posted opening cash')}</dt>
                        <dd>
                            <strong>{f.decimal(report.opening)}</strong>
                        </dd>
                    </div>
                    <div>
                        <dt>{t('Posted closing cash')}</dt>
                        <dd>
                            <strong>{f.decimal(report.closing)}</strong>
                        </dd>
                    </div>
                    <div>
                        <dt>{t('Tracked cash accounts')}</dt>
                        <dd>{f.number(report.accounts)}</dd>
                    </div>
                    <div>
                        <dt>{t('Ledger difference')}</dt>
                        <dd>{f.decimal(report.difference)}</dd>
                    </div>
                </dl>
                <p className="income-statement-title">
                    <CheckCircle2 size={16} aria-hidden="true" />
                    {t('Opening plus net movements equals closing.')}
                </p>
            </Panel>
            <Panel
                title={
                    <span className="income-statement-title">
                        {t('Movement breakdown')}
                        <HelpTip
                            label={t('Movement breakdown')}
                            ariaLabel={t('Movement breakdown')}
                        >
                            {t(
                                'Only equal transfers between two distinct cash accounts are identified as internal. Their inflow and outflow are included in total gross amounts. Everything else is unclassified.',
                            )}
                        </HelpTip>
                    </span>
                }
            >
                {report.period.entries === 0 && (
                    <p className="fw-empty">
                        {t(
                            'No posted cash movements were found for this period.',
                        )}
                    </p>
                )}
                <table
                    role="table"
                    aria-label={t('Movement breakdown')}
                    className="income-statement-table"
                >
                    <thead role="rowgroup">
                        <tr role="row">
                            <th scope="col" role="columnheader">
                                {t('Movement')}
                            </th>
                            {columns.map((column) => (
                                <th
                                    scope="col"
                                    role="columnheader"
                                    key={column}
                                >
                                    {labels[column]}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody role="rowgroup">
                        {rows.map(({ key, label, data }) => (
                            <tr
                                role="row"
                                key={key}
                                data-total={key === 'total' || undefined}
                            >
                                <th scope="row" role="rowheader">
                                    {label}
                                </th>
                                {columns.map((column) => (
                                    <td role="cell" key={column}>
                                        <span
                                            aria-hidden="true"
                                            className="income-statement-phone-label"
                                        >
                                            {labels[column]}
                                        </span>
                                        <span>
                                            {column === 'entries'
                                                ? f.number(data.entries)
                                                : f.decimal(data[column])}
                                        </span>
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Panel>
        </>
    );
}
