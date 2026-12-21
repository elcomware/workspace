import { router } from '@inertiajs/react';
import { Download, Printer } from 'lucide-react';
import { Button } from '@/components/v11/Button';
import { DateField } from '@/components/v11/DateField';
import { Panel } from '@/components/v11/Panel';
import { useFormat } from '@/lib/format';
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

const COLS: [string, string][] = [
    ['open', 'Opening'],
    ['move', 'Movements'],
    ['close', 'Closing'],
];

export function TrialBalanceSection({ shared, base, data }: Props) {
    const f = useFormat();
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
    const csv = `${base}/export/trial-balance?entity=${shared.entity.id}&as_at=${data.asAt}&from=${data.yearStart}`;

    return (
        <div className="fw-page">
            <Panel
                title={`Trial balance at ${f.date(data.asAt)}`}
                description={`Fiscal year from ${f.date(data.yearStart)} · ${shared.entity.name} · ${shared.entity.currency}`}
                actions={
                    <div className="fw-actions fw-noprint">
                        <DateField
                            label="As at"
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
                            Hide empty accounts
                        </label>
                        <a
                            className="v-button v-secondary v-size-md"
                            href={csv}
                            download
                        >
                            <Download size={14} aria-hidden="true" /> Download
                            CSV
                        </a>
                        <Button onClick={() => window.print()}>
                            <Printer size={14} aria-hidden="true" /> Print
                        </Button>
                    </div>
                }
            >
                {trial.balanced ? (
                    <p className="fw-notice">
                        <span className="fw-chip" data-tone="good">
                            Balanced
                        </span>{' '}
                        Total debits equal total credits in every column.
                    </p>
                ) : (
                    <p className="fw-notice" data-tone="bad" role="alert">
                        The books do not balance. Debits and credits differ in
                        at least one column. Do not close a period until this is
                        fixed.
                    </p>
                )}
                <div className="fw-scroll">
                    <table className="fw-table">
                        <thead>
                            <tr>
                                <th rowSpan={2}>Account</th>
                                {COLS.map(([, label]) => (
                                    <th
                                        key={label}
                                        colSpan={2}
                                        className="fw-num"
                                    >
                                        {label}
                                    </th>
                                ))}
                            </tr>
                            <tr>
                                {COLS.flatMap(([k]) => [
                                    <th key={k + 'd'} className="fw-num">
                                        Debit
                                    </th>,
                                    <th key={k + 'c'} className="fw-num">
                                        Credit
                                    </th>,
                                ])}
                            </tr>
                        </thead>
                        <tbody>
                            {trial.rows.length === 0 && (
                                <tr>
                                    <td colSpan={7} className="fw-empty">
                                        No account has activity yet. Turn off
                                        "Hide empty accounts" to see the whole
                                        chart.
                                    </td>
                                </tr>
                            )}
                            {[
                                ...new Set(trial.rows.map((r) => r.class)),
                            ].flatMap((cls) => {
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
                                                {COLS.flatMap(([k]) => [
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
                                            <td>Class {cls} total</td>
                                            {COLS.flatMap(([k]) => [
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
                                <td>Grand total</td>
                                {COLS.flatMap(([k]) => [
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
