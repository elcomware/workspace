import { Link } from '@inertiajs/react';
import { Panel } from '@/components/v11/Panel';
import { DataTable } from '@/components/v11/DataTable';
import { useFormat } from '@/lib/format';
import { financeUrl, useMoney } from './books';
import type { FinanceShared } from './types';

type Props = {
    shared: FinanceShared;
    base: string;
    data: {
        accounts: {
            id: number;
            code: string;
            name: string;
            ledgerName: string;
            kind: 'bank' | 'wallet' | 'cash' | 'other';
            maskedNumber: string | null;
            balance: string;
        }[];
        transactions: {
            id: number;
            date: string;
            reference: string;
            bank: string;
            amount: string;
            entryId: number | null;
        }[];
        total: string;
    };
};

const KIND = {
    bank: 'Bank account',
    wallet: 'Mobile money',
    cash: 'Cash desk',
    other: 'Other',
};

export function BankingSection({ shared, base, data }: Props) {
    const f = useFormat();
    const money = useMoney(shared.entity.currency);

    return (
        <div className="fw-page">
            <Panel
                title="Money you hold"
                description={'Total ' + money(data.total)}
            >
                {data.accounts.length === 0 ? (
                    <p className="fw-empty">
                        No bank, mobile money or cash accounts hold money yet.
                    </p>
                ) : (
                    <ul className="fw-list">
                        {data.accounts.map((a) => (
                            <li key={a.id}>
                                <div>
                                    <strong>{a.name}</strong>
                                    <small>
                                        {KIND[a.kind]} · {a.code}
                                        {a.maskedNumber
                                            ? ' · ' + a.maskedNumber
                                            : ''}
                                    </small>
                                </div>
                                <Link
                                    href={financeUrl(
                                        base,
                                        shared.entity.id,
                                        'ledger',
                                        { account: a.id },
                                    )}
                                    className="fw-num"
                                >
                                    {money(a.balance)}
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
            </Panel>
            <DataTable
                title="Bank transactions"
                empty="No bank transactions were imported."
                rows={data.transactions}
                columns={[
                    {
                        key: 'date',
                        label: 'Date',
                        value: (r) => r.date,
                        render: (r) => f.date(r.date),
                    },
                    {
                        key: 'bank',
                        label: 'Account',
                        value: (r) => r.bank,
                        filter: true,
                    },
                    {
                        key: 'reference',
                        label: 'Reference',
                        value: (r) => r.reference,
                    },
                    {
                        key: 'amount',
                        label: 'Amount',
                        value: (r) => Number(r.amount),
                        render: (r) => money(r.amount),
                        align: 'right',
                    },
                    {
                        key: 'entry',
                        label: 'Booked',
                        value: (r) => (r.entryId ? 'Yes' : 'No'),
                        filter: true,
                    },
                ]}
            />
        </div>
    );
}
