import { Link } from '@inertiajs/react';
import { Link2, Unlink2, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button } from '@/components/v11/Button';
import { Panel } from '@/components/v11/Panel';
import { DataTable } from '@/components/v11/DataTable';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { BankStatementImport, type ImportBank } from './BankStatementImport';
import {
    BankTransactionMatch,
    type BankMatchRow,
} from './BankTransactionMatch';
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
        transactions: BankMatchRow[];
        total: string;
    };
};

const MATCH_STATUS = {
    matched: 'Matched',
    unmatched: 'Unreconciled',
    legacy: 'Legacy journal link',
    review: 'Match needs review',
} as const;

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
    const [selected, setSelected] = useState<BankMatchRow>();
    const transactionArea = useRef<HTMLDivElement>(null);
    const closeMatch = () => {
        setSelected(undefined);
        requestAnimationFrame(() => transactionArea.current?.focus());
    };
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
            {selected && (
                <BankTransactionMatch
                    key={selected.id}
                    base={base}
                    entity={shared.entity.id}
                    row={selected}
                    close={closeMatch}
                />
            )}
            <div ref={transactionArea} tabIndex={-1}>
                <DataTable
                    actions={
                        shared.canManage
                            ? (row) =>
                                  row.matchStatus === 'legacy'
                                      ? []
                                      : [
                                            {
                                                label: t(
                                                    row.matchId
                                                        ? 'Remove bank match'
                                                        : 'Match to journal',
                                                ),
                                                icon: row.matchId
                                                    ? Unlink2
                                                    : Link2,
                                                run: () => setSelected(row),
                                            },
                                        ]
                            : undefined
                    }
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
                            render: (r) =>
                                f.decimal(r.amount) + ' ' + r.currency,
                            align: 'right',
                        },
                        {
                            key: 'entry',
                            label: t('Journal status'),
                            phone: 'meta',
                            value: (r) => t(MATCH_STATUS[r.matchStatus]),
                            filter: true,
                            render: (r) =>
                                r.entryId ? (
                                    <Link
                                        className="fw-chip"
                                        data-tone={
                                            r.matchStatus === 'review'
                                                ? 'warn'
                                                : undefined
                                        }
                                        href={financeUrl(
                                            base,
                                            shared.entity.id,
                                            'journals',
                                            { open: r.entryId },
                                        )}
                                    >
                                        {t(MATCH_STATUS[r.matchStatus])}
                                    </Link>
                                ) : (
                                    <span className="fw-chip" data-tone="warn">
                                        {t(MATCH_STATUS[r.matchStatus])}
                                    </span>
                                ),
                        },
                    ]}
                />
            </div>
        </div>
    );
}
