import '@Modules/Finance/resources/css/posted-cash-position.css';
import { Link } from '@inertiajs/react';
import { Link2, Scale, Unlink2, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { DataTable } from '@/components/design-system/DataTable';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import {
    BankStatementComparison,
    type ComparisonBank,
    type ComparisonAvailability,
} from './BankStatementComparison';
import { BankStatementImport, type ImportBank } from './BankStatementImport';
import {
    BankTransactionMatch,
    type BankMatchRow,
} from './BankTransactionMatch';
import { ReceivingInstructionsPanel } from './ReceivingInstructionsPanel';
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
        comparisonAccounts: ComparisonBank[];
        comparisonAvailability: ComparisonAvailability;
        transactions: BankMatchRow[];
        cashPosition: CashPosition;
    };
};

const CASH_POSITION_REASON = {
    requires_postgresql: 'Exact cash position requires PostgreSQL.',
    invalid_bank_mapping:
        'A bank account is linked to an ineligible ledger account.',
    ambiguous_bank_mapping:
        'More than one bank account uses the same ledger account.',
    bank_currency_mismatch:
        'A bank account uses a different currency from this entity.',
    mixed_ledger_currency: 'Posted cash currencies do not match this entity.',
    no_identified_accounts: 'No eligible cash accounts are configured.',
} as const;

type CashPosition = { asAt: string } & (
    | {
          state: 'available';
          currency: string;
          positive: string;
          negative: string;
          accounts: number;
      }
    | { state: 'unavailable'; reason: keyof typeof CASH_POSITION_REASON }
);

function PostedCashPosition({ position }: { position: CashPosition }) {
    const formatter = useFormat();
    const { t } = useT();
    const date = formatter.date(position.asAt);

    return (
        <section
            className="fw-cash-position"
            aria-label={t('Posted cash position')}
        >
            <header>
                <h3>{t('Posted cash position')}</h3>
                <small>
                    {date}
                    {position.state === 'available' &&
                        ' · ' + position.currency}
                </small>
            </header>
            {position.state === 'available' ? (
                <dl>
                    <div>
                        <dt>{t('Positive balances')}</dt>
                        <dd>
                            {formatter.decimal(position.positive)}{' '}
                            {position.currency}
                        </dd>
                    </div>
                    <div>
                        <dt>{t('Negative balances')}</dt>
                        <dd>
                            {formatter.decimal(position.negative)}{' '}
                            {position.currency}
                        </dd>
                    </div>
                </dl>
            ) : (
                <p className="fw-empty">
                    {t(CASH_POSITION_REASON[position.reason])}
                </p>
            )}
        </section>
    );
}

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
    const [comparing, setComparing] = useState(false);
    const compareAction = useRef<HTMLButtonElement>(null);
    const comparisonAccounts = data.comparisonAccounts ?? [];
    const comparisonUnavailable =
        shared.canManage && data.comparisonAvailability !== 'available';
    const canCompare =
        shared.canManage &&
        !comparisonUnavailable &&
        comparisonAccounts.length > 0;
    const closeComparison = () => {
        setComparing(false);
        requestAnimationFrame(() => compareAction.current?.focus());
    };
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
                title={t('Treasury ledger accounts')}
                actions={
                    (allowed || canCompare) && (
                        <div className="bank-compare-actions">
                            {canCompare && (
                                <Button
                                    ref={compareAction}
                                    aria-expanded={comparing}
                                    disabled={comparing || importing}
                                    onClick={() => setComparing(true)}
                                >
                                    <Scale size={16} aria-hidden="true" />
                                    {t('Compare statement')}
                                </Button>
                            )}
                            {allowed && (
                                <Button
                                    ref={action}
                                    variant="primary"
                                    aria-expanded={importing}
                                    aria-controls={
                                        importing
                                            ? 'bank-statement-import'
                                            : undefined
                                    }
                                    disabled={importing || comparing}
                                    onClick={() => setImporting(true)}
                                >
                                    <Upload size={16} aria-hidden="true" />
                                    {t('Import statement')}
                                </Button>
                            )}
                        </div>
                    )
                }
            >
                <PostedCashPosition position={data.cashPosition} />
                {shared.entities.some(
                    (entity) => entity.id === shared.entity.id,
                ) && (
                    <Link
                        href={`${base}/receivables-due?entity=${shared.entity.id}`}
                        className="v-button v-secondary v-size-sm"
                    >
                        {t('Receivables due')}
                    </Link>
                )}
                {data.accounts.length === 0 ? (
                    <p className="fw-empty">
                        {t('No treasury ledger accounts to show.')}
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
                {comparisonUnavailable && (
                    <p className="fw-empty">
                        {t('Exact statement comparison requires PostgreSQL.')}
                    </p>
                )}
                {shared.canManage && !allowed && (
                    <p className="fw-empty">
                        {t(
                            'No bank account for this entity can accept a statement.',
                        )}
                    </p>
                )}
            </Panel>
            {shared.canManage && (
                <ReceivingInstructionsPanel
                    key={shared.entity.id}
                    base={base}
                    entity={shared.entity.id}
                />
            )}
            {allowed && importing && (
                <BankStatementImport
                    base={base}
                    entity={shared.entity}
                    banks={importAccounts}
                    close={close}
                />
            )}
            {canCompare && comparing && (
                <BankStatementComparison
                    base={base}
                    entity={shared.entity.id}
                    banks={comparisonAccounts}
                    close={closeComparison}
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
