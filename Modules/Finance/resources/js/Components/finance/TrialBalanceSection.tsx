import { router } from '@inertiajs/react';
import { Download, Printer } from 'lucide-react';
import { Button } from '@/components/v11/Button';
import { DateField } from '@/components/v11/DateField';
import { Panel } from '@/components/v11/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { financeUrl, useMoney } from './books';
import type { FinanceShared, TrialData } from './types';

type Props = {
    shared: FinanceShared;
    base: string;
    data: {
        trial: TrialData;
        asAt: string;
        yearStart: string;
        hideEmpty: boolean;
    };
};

export function TrialBalanceSection({ shared, base, data }: Props) {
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
                hide_empty: data.hideEmpty ? 1 : 0,
                ...patch,
            }),
            {},
            {
                only: ['data'],
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );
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
        <article className="fw-trial-card" key={key} data-kind={kind}>
            <h3>{label}</h3>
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
                            <td>
                                {cell(values, period + '_debit') || money('0')}
                            </td>
                            <td>
                                {cell(values, period + '_credit') || money('0')}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </article>
    );
    const classTotal = (cls: number) => t('Class :class total', { class: cls });
    const csv = `${base}/export/trial-balance?entity=${shared.entity.id}&as_at=${data.asAt}&from=${data.yearStart}`;

    return (
        <div className="fw-page">
            <Panel
                title={t('Trial balance at :date', { date: f.date(data.asAt) })}
                description={t('Fiscal year from :date · :entity · :currency', {
                    date: f.date(data.yearStart),
                    entity: shared.entity.name,
                    currency: shared.entity.currency,
                })}
                actions={
                    <div className="fw-actions fw-noprint">
                        <DateField
                            label={t('As at')}
                            value={data.asAt}
                            onChange={(v) => go({ as_at: v })}
                        />
                        <label className="fw-chip">
                            <input
                                type="checkbox"
                                checked={data.hideEmpty}
                                onChange={(e) =>
                                    go({ hide_empty: e.target.checked ? 1 : 0 })
                                }
                            />{' '}
                            {t('Hide empty accounts')}
                        </label>
                        <a
                            className="v-button v-secondary v-size-md"
                            href={csv}
                            download
                        >
                            <Download size={14} aria-hidden="true" />{' '}
                            {t('Download CSV')}
                        </a>
                        <Button onClick={() => window.print()}>
                            <Printer size={14} aria-hidden="true" />{' '}
                            {t('Print')}
                        </Button>
                    </div>
                }
            >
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
