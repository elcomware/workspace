import { router } from '@inertiajs/react';
import { Download, Printer } from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { CheckboxField } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { financeUrl, useMoney } from './books';
import {
    CurrencyReportNotice,
    type CurrencyReportIssue,
} from './CurrencyReportNotice';
import type { FinanceShared, TrialData } from './types';

export type TrialBalanceData = {
    trial?: TrialData | null;
    asAt: string;
    yearStart: string;
    hideEmpty: boolean;
    explicitFrom: string;
};
type Props = {
    shared: FinanceShared;
    base: string;
    data: TrialBalanceData;
    reportIssue?: CurrencyReportIssue | null;
};

export function TrialBalanceSection({
    shared,
    base,
    data,
    reportIssue,
}: Props) {
    const f = useFormat();
    const { t } = useT();
    const cols = [
        ['open', t('Opening')],
        ['move', t('Movements')],
        ['close', t('Closing')],
    ] as const;
    const money = useMoney(shared.entity.currency);
    const { trial } = data;
    const go = (patch: Record<string, string | number>) =>
        router.get(
            financeUrl(base, shared.entity.id, 'trial-balance', {
                as_at: data.asAt,
                from: data.explicitFrom,
                hide_empty: data.hideEmpty ? 1 : 0,
                ...patch,
            }),
            {},
            {
                only: ['data', 'reportIssue'],
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );
    const title = t('Trial balance at :date', { date: f.date(data.asAt) });
    const description = data.yearStart
        ? t(
              data.explicitFrom
                  ? 'From :date · :entity · :currency'
                  : 'Fiscal year from :date · :entity · :currency',
              {
                  date: f.date(data.yearStart),
                  entity: shared.entity.name,
                  currency: shared.entity.currency,
              },
          )
        : `${shared.entity.name} · ${shared.entity.currency}`;
    const csv = `${base}/export/trial-balance?entity=${shared.entity.id}&as_at=${data.asAt}&from=${data.yearStart}&hide_empty=${data.hideEmpty ? 1 : 0}`;
    const actions = (
        <div className="fw-actions fw-noprint">
            <DateField
                label={t('As at')}
                emptyLabel={t('Select a date')}
                clearLabel={t('Clear date: :label', { label: t('As at') })}
                value={data.asAt}
                onChange={(v) => go({ as_at: v })}
            />
            {(data.explicitFrom ||
                reportIssue?.code === 'accounting_year_not_recorded' ||
                reportIssue?.code === 'invalid_ledger_range') && (
                <DateField
                    label={t('From')}
                    emptyLabel={t('Select a date')}
                    clearLabel={t('Clear date: :label', { label: t('From') })}
                    value={data.explicitFrom}
                    onChange={(v) => go({ from: v })}
                />
            )}
            <CheckboxField
                checked={data.hideEmpty}
                onChange={(checked) => go({ hide_empty: checked ? 1 : 0 })}
                label={t('Hide empty accounts')}
            />
            {!reportIssue && trial && (
                <>
                    <a
                        className="v-button v-secondary v-size-md"
                        href={csv}
                        download
                    >
                        <Download size={14} aria-hidden="true" />{' '}
                        {t('Download CSV')}
                    </a>
                    <Button onClick={() => window.print()}>
                        <Printer size={14} aria-hidden="true" /> {t('Print')}
                    </Button>
                </>
            )}
        </div>
    );
    if (reportIssue)
        return (
            <div className="fw-page">
                <Panel
                    title={title}
                    description={description}
                    actions={actions}
                />
                <CurrencyReportNotice
                    issue={reportIssue}
                    base={base}
                    entity={shared.entity}
                />
            </div>
        );
    if (!trial) return null;
    const cell = (row: Record<string, string | number>, key: string) =>
        Number(row[key]) ? money(row[key] as string) : '';
    const noActivity = t(
        'No account has activity yet. Turn off “Hide empty accounts” to see the whole chart.',
    );
    const groupIds = [...new Set(trial.rows.map((r) => r.class))];
    const balanceCard = (
        key: string | number,
        label: string,
        values: Record<string, string | number>,
        kind?: 'total' | 'class',
    ) => (
        <Panel
            className="fw-trial-card"
            key={key}
            data-kind={kind}
            title={label}
        >
            <table>
                <thead>
                    <tr>
                        <th scope="col">{t('Balance period')}</th>
                        <th scope="col">{t('Debit')}</th>
                        <th scope="col">{t('Credit')}</th>
                    </tr>
                </thead>
                <tbody>
                    {cols.map(([period, name]) => (
                        <tr key={period}>
                            <th scope="row">{name}</th>
                            <td className="fw-num">
                                {cell(values, period + '_debit') || money('0')}
                            </td>
                            <td className="fw-num">
                                {cell(values, period + '_credit') || money('0')}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </Panel>
    );
    const classTotal = (cls: number) => t('Class :class total', { class: cls });

    return (
        <div className="fw-page">
            <Panel title={title} description={description} actions={actions}>
                {trial.balanced ? (
                    <p className="fw-notice">
                        <span className="fw-chip" data-tone="good">
                            {t('Balanced')}
                        </span>{' '}
                        {t('Total debits equal total credits in every column.')}
                    </p>
                ) : (
                    <p className="fw-notice" data-tone="bad" role="alert">
                        {t(
                            'The books do not balance. Debits and credits differ in at least one column. Do not close a period until this is fixed.',
                        )}
                    </p>
                )}
                <div className="fw-trial-mobile">
                    {balanceCard(
                        'total',
                        t('Grand total'),
                        trial.totals,
                        'total',
                    )}
                    {trial.rows.length === 0 && (
                        <p className="fw-empty">{noActivity}</p>
                    )}
                    {groupIds.flatMap((cls) => {
                        const subtotal = trial.classes.find(
                            (c) => c.class === cls,
                        );
                        return [
                            ...trial.rows
                                .filter((row) => row.class === cls)
                                .map((row) =>
                                    balanceCard(
                                        row.id,
                                        row.code + ' · ' + row.name,
                                        row,
                                    ),
                                ),
                            subtotal &&
                                balanceCard(
                                    'class' + cls,
                                    classTotal(cls),
                                    subtotal,
                                    'class',
                                ),
                        ];
                    })}
                </div>
                <div className="fw-scroll fw-trial-desktop">
                    <table className="fw-table">
                        <thead>
                            <tr>
                                <th rowSpan={2} scope="col">
                                    {t('Account')}
                                </th>
                                {cols.map(([, label]) => (
                                    <th
                                        key={label}
                                        colSpan={2}
                                        scope="colgroup"
                                        className="fw-num"
                                    >
                                        {label}
                                    </th>
                                ))}
                            </tr>
                            <tr>
                                {cols.flatMap(([k]) => [
                                    <th key={k + 'd'} className="fw-num">
                                        {t('Debit')}
                                    </th>,
                                    <th key={k + 'c'} className="fw-num">
                                        {t('Credit')}
                                    </th>,
                                ])}
                            </tr>
                        </thead>
                        <tbody>
                            {trial.rows.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="fw-empty">
                                        {noActivity}
                                    </td>
                                </tr>
                            )}
                            {groupIds.flatMap((cls) => {
                                const sub = trial.classes.find(
                                    (c) => c.class === cls,
                                );

                                return [
                                    ...trial.rows
                                        .filter((r) => r.class === cls)
                                        .map((r) => (
                                            <tr key={r.id}>
                                                <td>
                                                    {r.code} · {r.name}
                                                </td>
                                                {cols.flatMap(([k]) => [
                                                    <td
                                                        key={k + 'd'}
                                                        className="fw-num"
                                                    >
                                                        {cell(r, k + '_debit')}
                                                    </td>,
                                                    <td
                                                        key={k + 'c'}
                                                        className="fw-num"
                                                    >
                                                        {cell(r, k + '_credit')}
                                                    </td>,
                                                ])}
                                            </tr>
                                        )),
                                    sub && (
                                        <tr
                                            key={'class' + cls}
                                            data-class="true"
                                        >
                                            <td>{classTotal(cls)}</td>
                                            {cols.flatMap(([k]) => [
                                                <td
                                                    key={k + 'd'}
                                                    className="fw-num"
                                                >
                                                    {money(
                                                        sub[
                                                            k + '_debit'
                                                        ] as string,
                                                    )}
                                                </td>,
                                                <td
                                                    key={k + 'c'}
                                                    className="fw-num"
                                                >
                                                    {money(
                                                        sub[
                                                            k + '_credit'
                                                        ] as string,
                                                    )}
                                                </td>,
                                            ])}
                                        </tr>
                                    ),
                                ];
                            })}
                        </tbody>
                        <tfoot>
                            <tr>
                                <td>{t('Grand total')}</td>
                                {cols.flatMap(([k]) => [
                                    <td key={k + 'd'} className="fw-num">
                                        {money(trial.totals[k + '_debit'])}
                                    </td>,
                                    <td key={k + 'c'} className="fw-num">
                                        {money(trial.totals[k + '_credit'])}
                                    </td>,
                                ])}
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </Panel>
        </div>
    );
}
