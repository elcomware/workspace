import { Head, router, usePage } from '@inertiajs/react';
import {
    CheckCircle2,
    ClipboardCheck,
    Clock3,
    Link2,
    ReceiptText,
    Search,
    X,
    XCircle,
} from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import {
    DataTable,
    type DataServerState,
} from '@/components/design-system/DataTable';
import { tableVisit } from '@/components/design-system/tableVisit';
import { Combobox } from '@/components/design-system/Controls';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { HelpTip } from '@/components/design-system/HelpTip';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '@Modules/Finance/resources/css/order-receipts.css';

type Status = 'pending' | 'approved' | 'rejected';
type Row = {
    id: number;
    orderId: number;
    order: string | null;
    account: string | null;
    invoice: string;
    currency: string;
    amount: string;
    minorUnits: number | null;
    status: Status;
    requested: string;
    decided: string | null;
    requester: string;
    reviewer: string;
    bank: string;
    canReview: boolean;
};
type Props = {
    organization: { slug: string; name: string };
    table: { rows: Row[]; serverState: DataServerState };
    selected: Row | null;
    counts: Record<string, number>;
};
type Order = {
    id: number;
    reference: string;
    accountName: string;
    currency: string;
    minorUnits: number;
    total: string;
    linked: boolean;
};
type Billing = {
    currency: string;
    minorUnits: number;
    total: string;
    verifiedReceived: string;
    remaining: string;
    state: 'collectible' | 'settled';
};
type Invoice = {
    id: number;
    reference: string;
    issuedOn: string;
    total: string;
};
type Options = {
    linked: boolean;
    invoice: string | null;
    billing: Billing | null;
    candidates: Invoice[];
    reviewers: { id: number; name: string }[];
};
type Source = {
    id: number;
    bankId: number;
    date: string;
    amount: string;
    bank: string;
};
type Review = {
    payer: string;
    evidence: string;
    binding: string;
    amount: string;
    currency: string;
    sourceReference: string;
    bookedOn: string;
    sourceStillMatches: boolean;
    allocationBlocked: boolean;
};
const labels = {
    pending: 'Pending receipt review',
    approved: 'Approved',
    rejected: 'Rejected',
} as const;

async function json<T>(
    url: string,
    signal?: AbortSignal,
    body?: object,
): Promise<T> {
    const cookie = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));
    const response = await fetch(url, {
        method: body ? 'POST' : 'GET',
        credentials: 'same-origin',
        cache: 'no-store',
        signal,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice(11) ?? ''),
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    if (!response.ok) {
        if (response.status === 422) {
            const x = (await response.json()) as {
                errors?: Record<string, string[]>;
            };
            throw new Error(Object.values(x.errors ?? {})[0]?.[0] ?? '');
        }
        throw new Error('');
    }
    return response.json() as Promise<T>;
}
function StatusChip({ status }: { status: Status }) {
    const { t } = useT();
    return (
        <span className="fr-receipt-status" data-kind={status}>
            <span aria-hidden />
            {t(labels[status])}
        </span>
    );
}
function Modal({
    title,
    close,
    children,
    busy = false,
}: {
    title: string;
    close: () => void;
    children: ReactNode;
    busy?: boolean;
}) {
    const { t } = useT();
    return (
        <NativeModalFrame
            aria-label={title}
            className="fr-receipt-dialog"
            onRequestClose={() => {
                if (!busy) close();
            }}
        >
            <div className="fr-receipt-modal-head">
                <h2>{title}</h2>
                <Button
                    variant="icon"
                    onClick={close}
                    disabled={busy}
                    aria-label={t('Close')}
                >
                    <X size={18} />
                </Button>
            </div>
            {children}
        </NativeModalFrame>
    );
}

function ReceiptForm({
    base,
    mode,
    close,
    finished,
}: {
    base: string;
    mode: 'link' | 'receipt';
    close: () => void;
    finished: (id?: number) => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const [search, setSearch] = useState(''),
        [orders, setOrders] = useState<Order[]>([]),
        [order, setOrder] = useState<Order | null>(null);
    const [options, setOptions] = useState<Options | null>(null),
        [choice, setChoice] = useState(''),
        [reviewer, setReviewer] = useState('');
    const [reference, setReference] = useState(''),
        [sources, setSources] = useState<Source[]>([]),
        [source, setSource] = useState<Source | null>(null);
    const [payer, setPayer] = useState(''),
        [evidence, setEvidence] = useState(''),
        [busy, setBusy] = useState(false),
        [loading, setLoading] = useState(true),
        [error, setError] = useState('');
    useEffect(() => {
        const ctl = new AbortController();
        const timer = setTimeout(() => {
            setLoading(true);
            setError('');
            void json<{ orders: Order[] }>(
                base + '/orders?' + new URLSearchParams({ search }),
                ctl.signal,
            )
                .then((x) => {
                    if (!ctl.signal.aborted)
                        setOrders(
                            x.orders.filter((o) =>
                                mode === 'link' ? !o.linked : o.linked,
                            ),
                        );
                })
                .catch(() => {
                    if (!ctl.signal.aborted)
                        setError(t('Could not load orders.'));
                })
                .finally(() => {
                    if (!ctl.signal.aborted) setLoading(false);
                });
        }, 220);
        return () => {
            clearTimeout(timer);
            ctl.abort();
        };
    }, [base, search, mode, t]);
    useEffect(() => {
        if (!order) return;
        const ctl = new AbortController();
        void json<Options>(
            base + '/orders/' + order.id + '/options',
            ctl.signal,
        )
            .then((x) => {
                if (!ctl.signal.aborted) setOptions(x);
            })
            .catch(() => {
                if (!ctl.signal.aborted)
                    setError(t('Could not load order details.'));
            });
        return () => ctl.abort();
    }, [base, order, t]);
    const orderChoices =
        order && !orders.some((x) => x.id === order.id)
            ? [order, ...orders]
            : orders;
    function pick(value: string) {
        setOrder(orderChoices.find((x) => String(x.id) === value) ?? null);
        setOptions(null);
        setChoice('');
        setReviewer('');
        setReference('');
        setSources([]);
        setSource(null);
        setError('');
    }
    async function findSource() {
        if (!order || !reference.trim() || busy) return;
        setBusy(true);
        setError('');
        setSources([]);
        setSource(null);
        try {
            const result = await json<{ sources: Source[] }>(
                base + '/orders/' + order.id + '/sources',
                undefined,
                { reference },
            );
            setSources(result.sources);
            if (!result.sources.length)
                setError(t('No eligible matched bank transaction was found.'));
        } catch (e) {
            setError(
                e instanceof Error && e.message
                    ? e.message
                    : t('Could not load bank transactions.'),
            );
        } finally {
            setBusy(false);
        }
    }
    async function submit() {
        if (!order || busy) return;
        setBusy(true);
        setError('');
        try {
            if (mode === 'link') {
                await json<{ id: number }>(base + '/link', undefined, {
                    order_id: order.id,
                    invoice_id: Number(choice),
                });
                finished();
            } else if (source) {
                const result = await json<{ id: number; status: Status }>(
                    base,
                    undefined,
                    {
                        order_id: order.id,
                        bank_id: source.bankId,
                        transaction_id: source.id,
                        reviewer_id: Number(reviewer),
                        payer,
                        evidence,
                    },
                );
                finished(result.id);
            }
        } catch (e) {
            setError(
                e instanceof Error && e.message
                    ? e.message
                    : t('Could not complete the action.'),
            );
        } finally {
            setBusy(false);
        }
    }
    const ready =
        mode === 'link'
            ? Boolean(order && choice && options && !options.linked)
            : Boolean(
                  order &&
                  options?.billing?.state === 'collectible' &&
                  source &&
                  reviewer &&
                  payer.trim() &&
                  evidence.trim(),
              );
    return (
        <Modal
            title={t(
                mode === 'link'
                    ? 'Link issued invoice'
                    : 'Submit receipt evidence',
            )}
            close={close}
            busy={busy}
        >
            <form
                className="fr-receipt-form"
                onSubmit={(e) => {
                    e.preventDefault();
                    void submit();
                }}
                autoComplete="off"
            >
                <p className="fr-receipt-help">
                    {t(
                        mode === 'link'
                            ? 'Review an existing issued invoice against the accepted order. This does not issue an invoice or record payment.'
                            : 'Record independently corroborated receipt evidence for a different authorized reviewer. Submission does not record payment.',
                    )}
                </p>
                <label>{t('Accepted order')}</label>
                <Combobox
                    label={t('Accepted order')}
                    value={order ? String(order.id) : ''}
                    onChange={pick}
                    required
                    options={orderChoices.map((x) => ({
                        value: String(x.id),
                        label: x.reference + ' · ' + x.accountName,
                    }))}
                    remote={{
                        onSearch: setSearch,
                        pending: loading,
                        emptyText: t('No matching orders.'),
                    }}
                />
                {order && (
                    <div className="fr-receipt-amount">
                        <span>
                            {order.reference} · {order.accountName}
                        </span>
                        <strong>
                            {f.money(
                                order.total,
                                order.currency,
                                order.minorUnits,
                            )}
                        </strong>
                    </div>
                )}
                {order && options === null && <small>{t('Loading…')}</small>}
                {options && mode === 'link' && (
                    <>
                        {options.linked ? (
                            <p>
                                {t('This order already has a linked invoice.')}
                            </p>
                        ) : (
                            <>
                                <label>{t('Matching issued invoice')}</label>
                                <Combobox
                                    label={t('Matching issued invoice')}
                                    value={choice}
                                    onChange={setChoice}
                                    required
                                    options={options.candidates.map((x) => ({
                                        value: String(x.id),
                                        label:
                                            x.reference +
                                            ' · ' +
                                            f.date(x.issuedOn) +
                                            ' · ' +
                                            f.money(
                                                x.total,
                                                order?.currency,
                                                order?.minorUnits,
                                            ),
                                    }))}
                                />
                                {options.candidates.length === 0 && (
                                    <p className="fr-receipt-help">
                                        {t(
                                            'No matching issued invoice is available. Review billing evidence in Invoices first.',
                                        )}
                                    </p>
                                )}
                                <small>
                                    {t(
                                        'The exact issued invoice and reviewed billing policy are checked again on linking.',
                                    )}
                                </small>
                            </>
                        )}
                    </>
                )}
                {options && mode === 'receipt' && (
                    <>
                        {options.billing?.state === 'collectible' ? (
                            <>
                                <dl className="fr-receipt-evidence">
                                    <div>
                                        <dt>{t('Invoice')}</dt>
                                        <dd>{options.invoice}</dd>
                                    </div>
                                    <div>
                                        <dt>{t('Verified received')}</dt>
                                        <dd>
                                            {f.money(
                                                options.billing
                                                    .verifiedReceived,
                                                options.billing.currency,
                                                options.billing.minorUnits,
                                            )}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt>{t('Remaining balance')}</dt>
                                        <dd>
                                            {f.money(
                                                options.billing.remaining,
                                                options.billing.currency,
                                                options.billing.minorUnits,
                                            )}
                                        </dd>
                                    </div>
                                </dl>
                                <label htmlFor="payment-source-reference">
                                    {t('Exact bank statement reference')}
                                </label>
                                <div className="fr-receipt-fieldline">
                                    <input
                                        id="payment-source-reference"
                                        value={reference}
                                        onChange={(e) => {
                                            setReference(e.target.value);
                                            setSources([]);
                                            setSource(null);
                                        }}
                                        maxLength={160}
                                    />
                                    <Button
                                        onClick={() => void findSource()}
                                        disabled={busy || !reference.trim()}
                                    >
                                        <Search size={16} />
                                        {t('Find transaction')}
                                    </Button>
                                </div>
                                {sources.length > 0 && (
                                    <>
                                        <label>
                                            {t('Matched bank transaction')}
                                        </label>
                                        <Combobox
                                            label={t(
                                                'Matched bank transaction',
                                            )}
                                            value={
                                                source ? String(source.id) : ''
                                            }
                                            onChange={(value) =>
                                                setSource(
                                                    sources.find(
                                                        (x) =>
                                                            String(x.id) ===
                                                            value,
                                                    ) ?? null,
                                                )
                                            }
                                            required
                                            options={sources.map((x) => ({
                                                value: String(x.id),
                                                label:
                                                    x.bank +
                                                    ' · ' +
                                                    f.date(x.date) +
                                                    ' · ' +
                                                    f.money(
                                                        x.amount,
                                                        order?.currency,
                                                        order?.minorUnits,
                                                    ),
                                            }))}
                                        />
                                    </>
                                )}
                                <label htmlFor="receipt-payer">
                                    {t('Corroborated payer name')}
                                </label>
                                <input
                                    id="receipt-payer"
                                    maxLength={120}
                                    value={payer}
                                    onChange={(e) => setPayer(e.target.value)}
                                    required
                                />
                                <label htmlFor="receipt-evidence">
                                    {t('Independent evidence reference')}
                                </label>
                                <input
                                    id="receipt-evidence"
                                    maxLength={160}
                                    value={evidence}
                                    onChange={(e) =>
                                        setEvidence(e.target.value)
                                    }
                                    required
                                />
                                <small>
                                    {t(
                                        'Do not enter credentials, account numbers or private links. The payer and evidence are visible only to the assigned reviewer.',
                                    )}
                                </small>
                                <label>{t('Independent reviewer')}</label>
                                <Combobox
                                    label={t('Independent reviewer')}
                                    value={reviewer}
                                    onChange={setReviewer}
                                    required
                                    options={options.reviewers.map((x) => ({
                                        value: String(x.id),
                                        label: x.name,
                                    }))}
                                />
                                {options.reviewers.length === 0 && (
                                    <small>
                                        {t(
                                            'No independent reviewer is available.',
                                        )}
                                    </small>
                                )}
                            </>
                        ) : (
                            <p className="fr-receipt-help">
                                {t(
                                    options.billing?.state === 'settled'
                                        ? 'This order is already settled.'
                                        : 'Verified billing is unavailable. Review the linked invoice and pending evidence first.',
                                )}
                            </p>
                        )}
                    </>
                )}
                {error && (
                    <p role="alert" className="fr-receipt-error">
                        {error}
                    </p>
                )}
                <div className="fr-receipt-actions">
                    <Button onClick={close} disabled={busy}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        type="submit"
                        variant="primary"
                        loading={busy}
                        disabled={!ready}
                    >
                        {t(
                            mode === 'link'
                                ? 'Link issued invoice'
                                : 'Submit for review',
                        )}
                    </Button>
                </div>
            </form>
        </Modal>
    );
}

function ReviewForm({
    base,
    row,
    close,
    finished,
}: {
    base: string;
    row: Row;
    close: () => void;
    finished: () => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const [data, setData] = useState<Review | null>(null),
        [error, setError] = useState(''),
        [busy, setBusy] = useState(false),
        [decision, setDecision] = useState<'approved' | 'rejected' | null>(
            null,
        );
    useEffect(() => {
        const ctl = new AbortController();
        void json<Review>(base + '/' + row.id + '/review', ctl.signal)
            .then((x) => {
                if (!ctl.signal.aborted) setData(x);
            })
            .catch((e) => {
                if (!ctl.signal.aborted)
                    setError(
                        e instanceof Error && e.message
                            ? e.message
                            : t('Review evidence is unavailable.'),
                    );
            });
        return () => ctl.abort();
    }, [base, row.id, t]);
    async function confirm() {
        if (!data || !decision || busy) return;
        setBusy(true);
        setError('');
        try {
            await json(base + '/' + row.id + '/decision', undefined, {
                binding: data.binding,
                decision,
            });
            setData(null);
            finished();
        } catch (e) {
            setError(
                e instanceof Error && e.message
                    ? e.message
                    : t('Could not complete the action.'),
            );
            setDecision(null);
        } finally {
            setBusy(false);
        }
    }
    return (
        <Modal title={t('Review receipt evidence')} close={close} busy={busy}>
            {data ? (
                <div className="fr-receipt-form">
                    <div className="fr-receipt-amount">
                        <span>
                            {row.order} · {row.invoice}
                        </span>
                        <strong>
                            {f.money(
                                data.amount,
                                data.currency,
                                row.minorUnits ?? undefined,
                            )}
                        </strong>
                    </div>
                    <dl className="fr-receipt-evidence">
                        <div>
                            <dt>{t('Corroborated payer name')}</dt>
                            <dd>{data.payer}</dd>
                        </div>
                        <div>
                            <dt>{t('Independent evidence reference')}</dt>
                            <dd>{data.evidence}</dd>
                        </div>
                        <div>
                            <dt>{t('Bank statement reference')}</dt>
                            <dd>{data.sourceReference || '—'}</dd>
                        </div>
                        <div>
                            <dt>{t('Booked on')}</dt>
                            <dd>
                                {data.bookedOn ? f.date(data.bookedOn) : '—'}
                            </dd>
                        </div>
                    </dl>
                    <p className="fr-receipt-help">
                        {t(
                            data.allocationBlocked
                                ? 'Online checkout is unresolved. Keep the bank evidence pending for reconciliation.'
                                : data.sourceStillMatches
                                  ? 'Confirm the payer, existing bank evidence and exact order. Approval verifies the receipt and records the allocation atomically.'
                                  : 'The bank source no longer matches. Do not approve. Reject the association or leave it pending for review.',
                        )}
                    </p>
                    {decision ? (
                        <div className="fr-receipt-confirm">
                            <strong>
                                {t(
                                    decision === 'approved'
                                        ? 'Confirm receipt approval?'
                                        : 'Reject this receipt association?',
                                )}
                            </strong>
                            <small>
                                {t(
                                    decision === 'approved'
                                        ? 'This records the verified receipt against the linked invoice.'
                                        : 'Rejection does not return funds or change the original bank record.',
                                )}
                            </small>
                            <div className="fr-receipt-actions">
                                <Button
                                    onClick={() => setDecision(null)}
                                    disabled={busy}
                                >
                                    {t('Cancel')}
                                </Button>
                                <Button
                                    variant={
                                        decision === 'approved'
                                            ? 'primary'
                                            : 'danger'
                                    }
                                    loading={busy}
                                    disabled={
                                        decision === 'approved' &&
                                        (data.allocationBlocked ||
                                            !data.sourceStillMatches)
                                    }
                                    onClick={() => void confirm()}
                                >
                                    {t(
                                        decision === 'approved'
                                            ? 'Approve receipt'
                                            : 'Reject evidence',
                                    )}
                                </Button>
                            </div>
                        </div>
                    ) : (
                        <div className="fr-receipt-actions">
                            <Button onClick={close}>{t('Close')}</Button>
                            <Button
                                variant="danger"
                                onClick={() => setDecision('rejected')}
                            >
                                {t('Reject evidence')}
                            </Button>
                            <Button
                                variant="primary"
                                disabled={
                                    data.allocationBlocked ||
                                    !data.sourceStillMatches
                                }
                                onClick={() => setDecision('approved')}
                            >
                                <CheckCircle2 size={16} />
                                {t('Approve receipt')}
                            </Button>
                        </div>
                    )}
                </div>
            ) : (
                !error && <p>{t('Loading…')}</p>
            )}
            {error && (
                <p role="alert" className="fr-receipt-error">
                    {error}
                </p>
            )}
        </Modal>
    );
}

export default function OrderReceipts({
    organization,
    table,
    selected,
    counts,
}: Props) {
    const { t } = useT();
    const f = useFormat();
    const { url } = usePage();
    const base = '/work/' + organization.slug + '/finance/order-receipts';
    const [mode, setMode] = useState<'link' | 'receipt' | null>(null),
        [reviewing, setReviewing] = useState<number | null>(null);
    function open(row: Row) {
        const query = new URLSearchParams(url.split('?')[1] ?? '');
        query.set('open', String(row.id));
        router.get(base + '?' + query, {}, { preserveScroll: true });
    }
    function finished(id?: number) {
        setMode(null);
        setReviewing(null);
        if (id) router.get(base + '?open=' + id, {}, { preserveScroll: true });
        else router.reload({ only: ['table', 'selected', 'counts'] });
    }
    const reviewRow =
        selected && reviewing === selected.id && selected.canReview
            ? selected
            : null;
    return (
        <>
            <Head title={t('Order receipt reviews')} />
            <div className="fr-receipt-root">
                <div className="fr-receipt-overview">
                    <div className="fr-receipt-counts">
                        {(['pending', 'approved', 'rejected'] as const).map(
                            (s) => {
                                const Icon =
                                    s === 'pending'
                                        ? Clock3
                                        : s === 'approved'
                                          ? CheckCircle2
                                          : XCircle;
                                return (
                                    <Panel
                                        key={s}
                                        className="fr-receipt-count"
                                        data-kind={s}
                                    >
                                        <span className="v-icon-tile is-sm">
                                            <Icon size={17} aria-hidden />
                                        </span>
                                        <span>{t(labels[s])}</span>
                                        <strong>
                                            {f.number(counts[s] ?? 0)}
                                        </strong>
                                    </Panel>
                                );
                            },
                        )}
                    </div>
                    <Panel
                        className="fr-receipt-work"
                        title={
                            <>
                                <span className="v-icon-tile is-sm">
                                    <ClipboardCheck size={16} aria-hidden />
                                </span>
                                {t('Manual Finance review')}
                                <HelpTip label={t('Manual Finance review')}>
                                    {t(
                                        'Only a designated independent reviewer can inspect and decide submitted payer evidence.',
                                    )}
                                </HelpTip>
                            </>
                        }
                    >
                        <div className="fr-receipt-actions">
                            <Button size="sm" onClick={() => setMode('link')}>
                                <Link2 size={15} />
                                {t('Link issued invoice')}
                            </Button>
                            <Button
                                size="sm"
                                variant="primary"
                                onClick={() => setMode('receipt')}
                            >
                                <ReceiptText size={15} />
                                {t('Submit receipt evidence')}
                            </Button>
                        </div>
                    </Panel>
                </div>
                <div className="fr-receipt-layout">
                    <DataTable
                        id="finance-order-receipts"
                        title={t('Receipt review register')}
                        rows={table.rows}
                        serverState={table.serverState}
                        onQueryChange={(q) =>
                            tableVisit(url, q, ['table', 'selected'])
                        }
                        maxPageSize={50}
                        inlineFilters
                        exportCurrentPage
                        empty={t('No receipt reviews yet.')}
                        columns={[
                            {
                                key: 'invoice',
                                label: t('Invoice'),
                                value: (r) => r.invoice,
                                phone: 'title',
                                render: (r) => (
                                    <button
                                        className="fr-receipt-link"
                                        type="button"
                                        onClick={() => open(r)}
                                        aria-pressed={selected?.id === r.id}
                                    >
                                        {r.invoice}
                                        <small>
                                            {r.order ?? '—'} ·{' '}
                                            {r.account ?? '—'}
                                        </small>
                                    </button>
                                ),
                            },
                            {
                                key: 'status',
                                label: t('Status'),
                                value: (r) => r.status,
                                filter: true,
                                facetLabel: (v) => t(labels[v as Status] ?? v),
                                phone: 'meta',
                                render: (r) => <StatusChip status={r.status} />,
                            },
                            {
                                key: 'currency',
                                label: t('Currency'),
                                value: (r) => r.currency,
                                filter: true,
                                phone: 'hide',
                            },
                            {
                                key: 'amount',
                                label: t('Amount'),
                                value: (r) => r.amount,
                                sortable: false,
                                align: 'right',
                                phone: 'meta',
                                render: (r) =>
                                    f.money(
                                        r.amount,
                                        r.currency,
                                        r.minorUnits ?? undefined,
                                    ),
                            },
                            {
                                key: 'requested',
                                label: t('Requested'),
                                value: (r) => r.requested,
                                phone: 'meta',
                                render: (r) => f.dateTime(r.requested),
                            },
                        ]}
                    />
                    <Panel
                        className="fr-receipt-inspector"
                        title={
                            <>
                                <span className="v-icon-tile is-sm">
                                    <ReceiptText size={17} />
                                </span>
                                {t('Receipt review')}
                            </>
                        }
                    >
                        {selected ? (
                            <>
                                <div className="fr-receipt-inspector-title">
                                    <strong>
                                        {selected.order ?? selected.invoice}
                                    </strong>
                                    <StatusChip status={selected.status} />
                                </div>
                                <div className="fr-receipt-amount">
                                    <span>{t('Amount')}</span>
                                    <strong>
                                        {f.money(
                                            selected.amount,
                                            selected.currency,
                                            selected.minorUnits ?? undefined,
                                        )}
                                    </strong>
                                </div>
                                <dl className="fr-receipt-evidence">
                                    <div>
                                        <dt>{t('Invoice')}</dt>
                                        <dd>{selected.invoice}</dd>
                                    </div>
                                    <div>
                                        <dt>{t('Client account')}</dt>
                                        <dd>{selected.account ?? '—'}</dd>
                                    </div>
                                    <div>
                                        <dt>{t('Bank account')}</dt>
                                        <dd>{selected.bank}</dd>
                                    </div>
                                    <div>
                                        <dt>{t('Requested by')}</dt>
                                        <dd>{selected.requester}</dd>
                                    </div>
                                    <div>
                                        <dt>{t('Independent reviewer')}</dt>
                                        <dd>{selected.reviewer}</dd>
                                    </div>
                                    <div>
                                        <dt>{t('Requested')}</dt>
                                        <dd>
                                            {f.dateTime(selected.requested)}
                                        </dd>
                                    </div>
                                    {selected.decided && (
                                        <div>
                                            <dt>{t('Decision date')}</dt>
                                            <dd>
                                                {f.dateTime(selected.decided)}
                                            </dd>
                                        </div>
                                    )}
                                </dl>
                                {selected.status === 'pending' && (
                                    <p className="fr-receipt-help">
                                        {t(
                                            'Pending evidence is not a verified payment. Only the assigned reviewer can open it.',
                                        )}
                                    </p>
                                )}
                                {selected.canReview && (
                                    <Button
                                        variant="primary"
                                        onClick={() =>
                                            setReviewing(selected.id)
                                        }
                                    >
                                        <ClipboardCheck size={16} />
                                        {t('Review receipt evidence')}
                                    </Button>
                                )}
                            </>
                        ) : (
                            <p className="fr-receipt-help">
                                {t(
                                    'Select a receipt review to see its details.',
                                )}
                            </p>
                        )}
                    </Panel>
                </div>
            </div>
            {mode && (
                <ReceiptForm
                    base={base}
                    mode={mode}
                    close={() => setMode(null)}
                    finished={finished}
                />
            )}
            {reviewRow && (
                <ReviewForm
                    base={base}
                    row={reviewRow}
                    close={() => setReviewing(null)}
                    finished={() => finished()}
                />
            )}
        </>
    );
}
