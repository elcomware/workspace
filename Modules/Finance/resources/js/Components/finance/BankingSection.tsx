import { Link } from '@inertiajs/react';
import { Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button } from '@/components/v11/Button';
import { Panel } from '@/components/v11/Panel';
import { DataTable } from '@/components/v11/DataTable';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { BankStatementImport, type ImportBank } from './BankStatementImport';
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
        importAccounts: ImportBank[];
        transactions: {
            id: number;
            date: string;
            reference: string;
            bank: string;
            bankId: number;
            currency: string;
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

export function BankingSection(props: Props) {
    return <BankingWorkspace key={props.shared.entity.id} {...props} />;
}

function BankingWorkspace({ shared, base, data }: Props) {
    const f = useFormat();
    const { t } = useT();
    const money = useMoney(shared.entity.currency);
    const [importing, setImporting] = useState(false);
    const action = useRef<HTMLButtonElement>(null);
    const importAccounts = data.importAccounts ?? [];
    const allowed = shared.canManage && importAccounts.length > 0;
    const close = () => {
        setImporting(false);
        requestAnimationFrame(() => action.current?.focus());
    };

    return (
        <div className="fw-page">
            <Panel
                title={t('Money you hold')}
                description={t('Total :amount', { amount: money(data.total) })}
                actions={
                    allowed && (
                        <Button
                            ref={action}
                            variant="primary"
                            aria-expanded={importing}
                            aria-controls={
                                importing ? 'bank-statement-import' : undefined
                            }
                            disabled={importing}
                            onClick={() => setImporting(true)}
                        >
                            <Upload size={16} aria-hidden="true" />
                            {t('Import statement')}
                        </Button>
                    )
                }
            >
                {data.accounts.length === 0 ? (
                    <p className="fw-empty">
                        {t(
                            'No bank, mobile money or cash accounts hold money yet.',
                        )}
                    </p>
                ) : (
                    <ul className="fw-list">
                        {data.accounts.map((a) => (
                            <li key={a.id}>
                                <div>
                                    <strong>{a.name}</strong>
                                    <small>
                                        {t(KIND[a.kind])} · {a.code}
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
                {shared.canManage && !allowed && (
                    <p className="fw-empty">
                        {t(
                            'No bank account for this entity can accept a statement.',
                        )}
                    </p>
                )}
            </Panel>
            {allowed && importing && (
                <BankStatementImport
                    base={base}
                    entity={shared.entity}
                    banks={importAccounts}
                    close={close}
                />
            )}
            <DataTable
                title={t('Bank transactions')}
                help={t(
                    'Shows the latest 200 bank transactions for this entity. Importing records transactions but does not post or reconcile them.',
                )}
                empty={t('No bank transactions were imported.')}
                rows={data.transactions}
                columns={[
                    {
                        key: 'date',
                        label: t('Date'),
                        phone: 'meta',
                        value: (r) => r.date,
                        render: (r) => f.date(r.date),
                    },
                    {
                        key: 'bank',
                        label: t('Account'),
                        value: (r) => r.bank,
                        filter: true,
                    },
                    {
                        key: 'reference',
                        label: t('Reference'),
                        phone: 'title',
                        value: (r) => r.reference,
                    },
                    {
                        key: 'amount',
                        label: t('Amount'),
                        phone: 'meta',
                        value: (r) => r.amount,
                        sortable: false,
                        render: (r) => f.decimal(r.amount) + ' ' + r.currency,
                        align: 'right',
                    },
                    {
                        key: 'entry',
                        label: t('Journal status'),
                        phone: 'meta',
                        value: (r) =>
                            t(r.entryId ? 'Linked to journal' : 'Unreconciled'),
                        filter: true,
                        render: (r) =>
                            r.entryId ? (
                                <Link
                                    className="fw-chip"
                                    href={financeUrl(
                                        base,
                                        shared.entity.id,
                                        'journals',
                                        { open: r.entryId },
                                    )}
                                >
                                    {t('Linked to journal')}
                                </Link>
                            ) : (
                                <span className="fw-chip" data-tone="warn">
                                    {t('Unreconciled')}
                                </span>
                            ),
                    },
                ]}
            />
        </div>
    );
}
