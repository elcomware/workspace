import { Link, router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import {
    CurrencyReportNotice,
    type CurrencyReportIssue,
} from './CurrencyReportNotice';
import { financeUrl, useMoney } from './books';
import { journalName } from './types';
import type { AccountChoice, FinanceShared, LedgerRow } from './types';

export type LedgerData = {
    accountChoices: AccountChoice[];
    accountId: number | null;
    from: string;
    explicitFrom: string;
    to: string;
    ledger?: {
        opening: string;
        closing: string;
        total: number;
        page: number;
        perPage: number;
        rows: LedgerRow[];
    } | null;
};
type Props = {
    shared: FinanceShared;
    base: string;
    data: LedgerData;
    reportIssue?: CurrencyReportIssue | null;
};

function dateInput(value: string): string {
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
}

/** One account's movements in date order with the balance after each line. */
export function LedgerSection({ shared, base, data, reportIssue }: Props) {
    const f = useFormat();
    const { t } = useT();
    const money = useMoney(shared.entity.currency);
    const { ledger } = data;
    const go = (patch: Record<string, string | number | null>) =>
        router.get(
            financeUrl(base, shared.entity.id, 'ledger', {
                account: data.accountId,
                from: data.explicitFrom,
                to: data.to,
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
    const pages = ledger
        ? Math.max(1, Math.ceil(ledger.total / ledger.perPage))
        : 1;
    const csv =
        !reportIssue && data.accountId
            ? `${base}/export/ledger?entity=${shared.entity.id}&account=${data.accountId}&from=${data.from}&to=${data.to}`
            : null;

    return (
        <div className="fw-page">
            <Panel
                title={t('General ledger')}
                description={t(
                    'Pick an account to see every movement and the balance after each one.',
                )}
            >
                <div className="fw-scope">
                    <Combobox
                        label={t('Account')}
                        placeholder={t('Choose an account')}
                        options={data.accountChoices.map((a) => ({
                            value: String(a.value),
                            label: a.label,
                        }))}
                        value={data.accountId ? String(data.accountId) : ''}
                        onChange={(v) => go({ account: v, page: 1 })}
                    />
                    <DateField
                        label={t('From')}
                        emptyLabel={t('Select a date')}
                        clearLabel={t('Clear date: :label', {
                            label: t('From'),
                        })}
                        value={dateInput(data.from)}
                        onChange={(v) => go({ from: v, page: 1 })}
                    />
                    <DateField
                        label={t('To')}
                        emptyLabel={t('Select a date')}
                        clearLabel={t('Clear date: :label', { label: t('To') })}
                        value={dateInput(data.to)}
                        onChange={(v) => go({ to: v, page: 1 })}
                    />
                    {csv && (
                        <a
                            className="v-button v-secondary v-size-md"
                            href={csv}
                            download
                        >
                            <Download size={14} aria-hidden="true" />{' '}
                            {t('Download CSV')}
                        </a>
                    )}
                </div>
            </Panel>
            {reportIssue ? (
                <CurrencyReportNotice
                    issue={reportIssue}
                    base={base}
                    entity={shared.entity}
                    accountLabel={
                        data.accountChoices.find(
                            (a) => a.value === reportIssue.accountId,
                        )?.label
                    }
                />
            ) : !ledger ? (
                <p className="fw-notice">
                    {t('Choose an account to read its ledger.')}
                </p>
            ) : (
                <Panel
                    title={`Balance ${money(ledger.opening)} at start, ${money(ledger.closing)} at end`}
                    description={`${f.date(data.from)} to ${f.date(data.to)} · debit balances are positive`}
                >
                    {ledger.rows.length === 0 ? (
                        <p className="fw-empty">No movements in this range.</p>
                    ) : (
                        <div className="fw-scroll">
                            <table className="fw-table">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Journal</th>
                                        <th>Number</th>
                                        <th>Description</th>
                                        <th className="fw-num">Debit</th>
                                        <th className="fw-num">Credit</th>
                                        <th className="fw-num">Balance</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td colSpan={6}>Opening balance</td>
                                        <td className="fw-num">
                                            {money(ledger.opening)}
                                        </td>
                                    </tr>
                                    {ledger.rows.map((r) => (
                                        <tr key={r.id}>
                                            <td>{f.date(r.date)}</td>
                                            <td>{journalName(r.journal)}</td>
                                            <td>
                                                <Link
                                                    href={financeUrl(
                                                        base,
                                                        shared.entity.id,
                                                        'journals',
                                                        { open: r.entry_id },
                                                    )}
                                                >
                                                    {r.reference}
                                                </Link>
                                            </td>
                                            <td>{r.description}</td>
                                            <td className="fw-num">
                                                {Number(r.debit)
                                                    ? money(r.debit)
                                                    : ''}
                                            </td>
                                            <td className="fw-num">
                                                {Number(r.credit)
                                                    ? money(r.credit)
                                                    : ''}
                                            </td>
                                            <td className="fw-num">
                                                {money(r.balance)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                                <tfoot>
                                    <tr>
                                        <td colSpan={6}>Closing balance</td>
                                        <td className="fw-num">
                                            {money(ledger.closing)}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    )}
                    {pages > 1 && (
                        <div className="fw-actions">
                            <Button
                                disabled={ledger.page <= 1}
                                onClick={() => go({ page: ledger.page - 1 })}
                            >
                                Previous
                            </Button>
                            <span>
                                Page {ledger.page} of {pages}
                            </span>
                            <Button
                                disabled={ledger.page >= pages}
                                onClick={() => go({ page: ledger.page + 1 })}
                            >
                                Next
                            </Button>
                        </div>
                    )}
                </Panel>
            )}
        </div>
    );
}
