import { Head, router, usePage } from '@inertiajs/react';
import {
    CheckCircle2,
    ClipboardCheck,
    Clock3,
    ShieldAlert,
    ShieldCheck,
    ShieldX,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import {
    DataTable,
    type DataServerState,
} from '@/components/design-system/DataTable';
import { HelpTip } from '@/components/design-system/HelpTip';
import { TabList } from '@/components/design-system/TabList';
import { Panel } from '@/components/design-system/Panel';
import { tableVisit } from '@/components/design-system/tableVisit';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import {
    orderReviewJson as json,
    OrderReviewModal as Modal,
} from '../../Components/finance/OrderReviewShared';

import {
    OrderDisputeRelease,
    type ReleaseSummary,
} from '../../Components/finance/OrderDisputeRelease';

import {
    OrderRefundReview,
    type RefundSummary,
} from '../../Components/finance/OrderRefundReview';

type Status =
    | 'pending'
    | 'continued'
    | 'dismissed'
    | 'released'
    | 'unavailable';
type BillingState = 'collectible' | 'settled' | 'unavailable' | null;
type Row = {
    id: number;
    orderId: number;
    order: string | null;
    account: string | null;
    invoice: string;
    total: string;
    currency: string;
    minorUnits: number;
    status: Status;
    requested: string;
    decided: string | null;
    observedState: BillingState;
    observedReceived: string | null;
    requester: string;
    reviewer: string;
    canReview: boolean;
};
type Selected = Row & {
    activeHolds: number | null;
    currentState: BillingState;
    currentReceived: string | null;
    release: ReleaseSummary | null;
    refund: RefundSummary | null;
};
type Props = {
    organization: { slug: string; name: string };
    table: { rows: Row[]; serverState: DataServerState };
    selected: Selected | null;
    counts: Record<string, number>;
};
type Choice = {
    id: number;
    reference: string;
    accountName: string;
    currency: string;
    minorUnits: number;
    total: string;
    invoice: string;
};
type Options = {
    invoice: string;
    currentState: BillingState;
    currentReceived: string | null;
    activeHolds: number | null;
    reviewers: { id: number; name: string }[];
};
type Review = {
    reviewHandle: string;
    reason: string;
    observedState: BillingState;
    observedReceived: string | null;
    total: string;
    currency: string;
    minorUnits: number;
    activeHolds: number | null;
};
type Outcome = 'continue_hold' | 'dismiss';

const labels: Record<Status, string> = {
    pending: 'Pending dispute review',
    continued: 'Hold retained',
    dismissed: 'Dispute dismissed',
    released: 'Case hold released',
    unavailable: 'Evidence unavailable',
};
const reasonLabels: Record<string, string> = {
    source_discrepancy: 'Source discrepancy',
    possible_duplicate: 'Possible duplicate',
    contested_payment: 'Contested payment',
    other: 'Other',
};
const billingLabels: Record<string, string> = {
    collectible: 'Collectible',
    settled: 'Verified settled',
    unavailable: 'Billing unavailable',
};

function StatusChip({ status }: { status: Status }) {
    const { t } = useT();
    return (
        <span className="fr-review-status" data-kind={status}>
            <span aria-hidden />
            {t(labels[status])}
        </span>
    );
}
function BillingFacts({
    state,
    received,
    currency,
    minorUnits,
}: {
    state: BillingState;
    received: string | null;
    currency: string;
    minorUnits: number;
}) {
    const { t } = useT();
    const f = useFormat();
    return (
        <>
            <div>
                <dt>{t('Billing state')}</dt>
                <dd>{t(billingLabels[state ?? 'unavailable'])}</dd>
            </div>
            <div>
                <dt>{t('Verified received')}</dt>
                <dd>
                    {received === null
                        ? t('Unavailable')
                        : f.money(received, currency, minorUnits)}
                </dd>
            </div>
        </>
    );
}
function HoldCount({ value }: { value: number | null }) {
    const { t } = useT();
    const f = useFormat();
    return (
        <div className="fr-review-holds">
            <span>
                <ShieldAlert size={17} aria-hidden />{' '}
                {t('Active case holds on order')}
            </span>
            <strong>
                {value === null ? t('Unavailable') : f.number(value)}
            </strong>
        </div>
    );
}

function OpenDispute({
    base,
    close,
    finished,
}: {
    base: string;
    close: () => void;
    finished: (id: number) => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const [search, setSearch] = useState(''),
        [choices, setChoices] = useState<Choice[]>([]),
        [order, setOrder] = useState<Choice | null>(null),
        [options, setOptions] = useState<Options | null>(null);
    const [reviewer, setReviewer] = useState(''),
        [reason, setReason] = useState(''),
        [loading, setLoading] = useState(true),
        [busy, setBusy] = useState(false),
        [error, setError] = useState('');
    const [requestId] = useState(() => crypto.randomUUID());
    useEffect(() => {
        const ctrl = new AbortController();
        const timer = setTimeout(() => {
            setLoading(true);
            setError('');
            void json<{ orders: Choice[] }>(
                base + '/orders?' + new URLSearchParams({ search }),
                ctrl.signal,
            )
                .then((x) => {
                    if (!ctrl.signal.aborted) setChoices(x.orders);
                })
                .catch(() => {
                    if (!ctrl.signal.aborted)
                        setError(t('Could not load orders.'));
                })
                .finally(() => {
                    if (!ctrl.signal.aborted) setLoading(false);
                });
        }, 220);
        return () => {
            clearTimeout(timer);
            ctrl.abort();
        };
    }, [base, search, t]);
    useEffect(() => {
        if (!order) return;
        const ctrl = new AbortController();
        void json<Options>(
            base + '/orders/' + order.id + '/options',
            ctrl.signal,
        )
            .then((x) => {
                if (!ctrl.signal.aborted) setOptions(x);
            })
            .catch(() => {
                if (!ctrl.signal.aborted)
                    setError(t('Could not load order details.'));
            });
        return () => ctrl.abort();
    }, [base, order, t]);
    const visible =
        order && !choices.some((x) => x.id === order.id)
            ? [order, ...choices]
            : choices;
    function choose(id: string) {
        setOrder(visible.find((x) => String(x.id) === id) ?? null);
        setOptions(null);
        setReviewer('');
        setError('');
    }
    async function submit() {
        if (!order || !options || !reason || !reviewer || busy) return;
        setBusy(true);
        setError('');
        try {
            const result = await json<{ id: number }>(base, undefined, {
                order_id: order.id,
                reviewer_id: Number(reviewer),
                request_id: requestId,
                reason,
            });
            finished(result.id);
        } catch (e) {
            setError(
                e instanceof Error && e.message
                    ? e.message
                    : t('Could not complete the action.'),
            );
            setBusy(false);
        }
    }
    return (
        <Modal title={t('Open dispute')} close={close} busy={busy}>
            <form
                className="fr-review-form"
                onSubmit={(e) => {
                    e.preventDefault();
                    void submit();
                }}
            >
                <p className="fr-review-help">
                    {t(
                        'Opening a dispute records a hold for this case. It does not move money or change the invoice.',
                    )}
                </p>
                <label>{t('Linked order or invoice')}</label>
                <Combobox
                    label={t('Linked order or invoice')}
                    value={order ? String(order.id) : ''}
                    onChange={choose}
                    required
                    options={visible.map((x) => ({
                        value: String(x.id),
                        label:
                            x.reference +
                            ' · ' +
                            x.invoice +
                            ' · ' +
                            x.accountName,
                    }))}
                    remote={{
                        onSearch: setSearch,
                        pending: loading,
                        emptyText: t('No matching linked orders.'),
                    }}
                />
                {order && (
                    <div className="fr-review-amount">
                        <span>
                            {order.reference} · {order.invoice}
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
                {order && !options && !error && <small>{t('Loading…')}</small>}
                {order && options && (
                    <>
                        <dl className="fr-review-evidence">
                            <BillingFacts
                                state={options.currentState}
                                received={options.currentReceived}
                                currency={order.currency}
                                minorUnits={order.minorUnits}
                            />
                        </dl>
                        <HoldCount value={options.activeHolds} />
                        <label>{t('Dispute reason')}</label>
                        <Combobox
                            label={t('Dispute reason')}
                            value={reason}
                            onChange={setReason}
                            required
                            options={Object.entries(reasonLabels).map(
                                ([value, label]) => ({
                                    value,
                                    label: t(label),
                                }),
                            )}
                        />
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
                                {t('No independent reviewer is available.')}
                            </small>
                        )}
                    </>
                )}
                {error && (
                    <p className="fr-review-error" role="alert">
                        {error}
                    </p>
                )}
                <div className="fr-review-actions">
                    <Button disabled={busy} onClick={close}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        type="submit"
                        variant="primary"
                        loading={busy}
                        disabled={
                            !order || !options || !reason || !reviewer || busy
                        }
                    >
                        <ShieldAlert size={16} />
                        {t('Open dispute')}
                    </Button>
                </div>
            </form>
        </Modal>
    );
}

function ReviewDispute({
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
        [outcome, setOutcome] = useState<Outcome | null>(null),
        [busy, setBusy] = useState(false),
        [error, setError] = useState('');
    useEffect(() => {
        const ctrl = new AbortController();
        void json<Review>(base + '/' + row.id + '/review', ctrl.signal)
            .then((x) => {
                if (!ctrl.signal.aborted) setData(x);
            })
            .catch((e) => {
                if (!ctrl.signal.aborted)
                    setError(
                        e instanceof Error && e.message
                            ? e.message
                            : t('Review evidence is unavailable.'),
                    );
            });
        return () => ctrl.abort();
    }, [base, row.id, t]);
    async function confirm() {
        if (!data || !outcome || busy) return;
        setBusy(true);
        setError('');
        try {
            await json(base + '/' + row.id + '/decision', undefined, {
                review: data.reviewHandle,
                outcome,
            });
            finished();
        } catch (e) {
            setError(
                e instanceof Error && e.message
                    ? e.message
                    : t('Could not complete the action.'),
            );
            setBusy(false);
        }
    }
    return (
        <Modal title={t('Review dispute')} close={close} busy={busy}>
            <div className="fr-review-form">
                {data ? (
                    <>
                        <div className="fr-review-amount">
                            <span>
                                {row.order ?? '—'} · {row.invoice}
                            </span>
                            <strong>
                                {f.money(
                                    data.total,
                                    data.currency,
                                    data.minorUnits,
                                )}
                            </strong>
                        </div>
                        <dl className="fr-review-evidence">
                            <div>
                                <dt>{t('Dispute reason')}</dt>
                                <dd>
                                    {t(reasonLabels[data.reason] ?? 'Other')}
                                </dd>
                            </div>
                            <div>
                                <dt>{t('Evidence recorded at request')}</dt>
                                <dd>{f.dateTime(row.requested)}</dd>
                            </div>
                            <BillingFacts
                                state={data.observedState}
                                received={data.observedReceived}
                                currency={data.currency}
                                minorUnits={data.minorUnits}
                            />
                        </dl>
                        <HoldCount value={data.activeHolds} />
                        <p className="fr-review-help">
                            {t(
                                'This decision applies to this case only. Other active holds remain independent.',
                            )}
                        </p>
                        {outcome ? (
                            <div className="fr-review-confirm">
                                <strong>
                                    {t(
                                        outcome === 'continue_hold'
                                            ? 'Confirm continued hold?'
                                            : 'Confirm dispute dismissal?',
                                    )}
                                </strong>
                                <small>
                                    {t(
                                        outcome === 'continue_hold'
                                            ? 'This case remains on hold after the decision.'
                                            : 'Only this case’s hold is released. No payment or refund is made.',
                                    )}
                                </small>
                                <div className="fr-review-actions">
                                    <Button
                                        disabled={busy}
                                        onClick={() => setOutcome(null)}
                                    >
                                        {t('Cancel')}
                                    </Button>
                                    <Button
                                        variant={
                                            outcome === 'continue_hold'
                                                ? 'primary'
                                                : 'danger'
                                        }
                                        loading={busy}
                                        onClick={() => void confirm()}
                                    >
                                        {t(
                                            outcome === 'continue_hold'
                                                ? 'Continue hold'
                                                : 'Dismiss dispute',
                                        )}
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            <div className="fr-review-actions">
                                <Button onClick={close}>{t('Close')}</Button>
                                <Button
                                    variant="danger"
                                    onClick={() => setOutcome('dismiss')}
                                >
                                    {t('Dismiss dispute')}
                                </Button>
                                <Button
                                    variant="primary"
                                    onClick={() => setOutcome('continue_hold')}
                                >
                                    <ShieldCheck size={16} />
                                    {t('Continue hold')}
                                </Button>
                            </div>
                        )}
                    </>
                ) : (
                    !error && <p>{t('Loading…')}</p>
                )}
                {error && (
                    <p className="fr-review-error" role="alert">
                        {error}
                    </p>
                )}
            </div>
        </Modal>
    );
}

export default function OrderDisputes({
    organization,
    table,
    selected,
    counts,
}: Props) {
    const { t } = useT();
    const f = useFormat();
    const { url } = usePage();
    const base = '/work/' + organization.slug + '/finance/order-disputes';
    const [opening, setOpening] = useState(false),
        [reviewing, setReviewing] = useState<number | null>(null);
    type CaseTab = 'facts' | 'release' | 'refund';
    const [caseTab, setCaseTab] = useState<{ id: number; tab: CaseTab } | null>(
        null,
    );
    const showRefund = Boolean(
        selected?.refund &&
        (selected.refund.enabled ||
            selected.refund.returnEnabled ||
            selected.refund.history.length),
    );
    const inspectorTab: CaseTab =
        selected &&
        caseTab?.id === selected.id &&
        (caseTab.tab !== 'refund' || showRefund)
            ? caseTab.tab
            : 'facts';
    function open(row: Row) {
        const query = new URLSearchParams(url.split('?')[1] ?? '');
        query.set('open', String(row.id));
        router.get(base + '?' + query, {}, { preserveScroll: true });
    }
    function finish(id?: number) {
        setOpening(false);
        setReviewing(null);
        if (id) router.get(base + '?open=' + id, {}, { preserveScroll: true });
        else router.reload({ only: ['table', 'selected', 'counts'] });
    }
    const reviewRow =
        selected && reviewing === selected.id && selected.canReview
            ? selected
            : null;
    const statuses: Status[] = [
        'pending',
        'continued',
        'dismissed',
        'released',
    ];
    if ((counts.unavailable ?? 0) > 0) statuses.push('unavailable');
    return (
        <>
            <Head title={t('Order disputes')} />
            <div className="fr-review-root">
                <div className="fr-review-overview">
                    <div className="fr-review-counts fr-dispute-counts">
                        {statuses.map((status) => {
                            const Icon =
                                status === 'pending'
                                    ? Clock3
                                    : status === 'continued'
                                      ? ShieldAlert
                                      : status === 'dismissed' ||
                                          status === 'released'
                                        ? CheckCircle2
                                        : ShieldX;
                            return (
                                <Panel
                                    key={status}
                                    className="fr-review-count"
                                    data-kind={status}
                                >
                                    <span className="v-icon-tile is-sm">
                                        <Icon size={17} aria-hidden />
                                    </span>
                                    <span>{t(labels[status])}</span>
                                    <strong>
                                        {f.number(counts[status] ?? 0)}
                                    </strong>
                                </Panel>
                            );
                        })}
                    </div>
                    <Panel
                        className="fr-review-work"
                        title={
                            <>
                                <span className="v-icon-tile is-sm">
                                    <ShieldAlert size={16} aria-hidden />
                                </span>
                                {t('Independent dispute review')}
                                <HelpTip
                                    label={t('Independent dispute review')}
                                >
                                    {t(
                                        'A dispute holds only its own case; this workspace does not issue refunds.',
                                    )}
                                </HelpTip>
                            </>
                        }
                    >
                        <div className="fr-review-actions">
                            <Button
                                size="sm"
                                variant="primary"
                                onClick={() => setOpening(true)}
                            >
                                <ShieldAlert size={15} />
                                {t('Open dispute')}
                            </Button>
                        </div>
                    </Panel>
                </div>
                <div className="fr-review-layout">
                    <DataTable
                        id="finance-order-disputes"
                        title={t('Dispute register')}
                        rows={table.rows}
                        serverState={table.serverState}
                        onQueryChange={(q) =>
                            tableVisit(url, q, ['table', 'selected'])
                        }
                        inlineFilters
                        maxPageSize={50}
                        exportCurrentPage
                        empty={t('No disputes yet.')}
                        columns={[
                            {
                                key: 'invoice',
                                label: t('Invoice'),
                                value: (r) => r.invoice,
                                phone: 'title',
                                render: (r) => (
                                    <button
                                        className="fr-review-link"
                                        type="button"
                                        onClick={() => open(r)}
                                        aria-pressed={selected?.id === r.id}
                                    >
                                        {r.invoice}
                                        <small>
                                            {t('Case #:id', { id: r.id })} ·{' '}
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
                                key: 'total',
                                label: t('Order total'),
                                value: (r) => r.total,
                                sortable: false,
                                align: 'right',
                                phone: 'meta',
                                render: (r) => (
                                    <span className="fr-dispute-money">
                                        {f.money(
                                            r.total,
                                            r.currency,
                                            r.minorUnits,
                                        )}
                                    </span>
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
                        className="fr-review-inspector"
                        title={
                            <>
                                <span className="v-icon-tile is-sm">
                                    <ClipboardCheck size={16} aria-hidden />
                                </span>
                                {t('Dispute details')}
                            </>
                        }
                    >
                        {selected ? (
                            <>
                                <div className="fr-review-inspector-title">
                                    <strong>
                                        {t('Case #:id', { id: selected.id })} ·{' '}
                                        {selected.order ?? '—'}
                                    </strong>
                                    <StatusChip status={selected.status} />
                                </div>
                                <div className="fr-review-amount">
                                    <span>{t('Order total')}</span>
                                    <strong>
                                        {f.money(
                                            selected.total,
                                            selected.currency,
                                            selected.minorUnits,
                                        )}
                                    </strong>
                                </div>
                                <HoldCount value={selected.activeHolds} />
                                {selected.release && (
                                    <TabList<CaseTab>
                                        id="dispute-inspector"
                                        label={t('Dispute details')}
                                        attached
                                        value={inspectorTab}
                                        items={[
                                            {
                                                id: 'facts',
                                                label: t('Case facts'),
                                                panelId:
                                                    'dispute-inspector-panel-facts',
                                            },
                                            {
                                                id: 'release',
                                                label: t('Hold release'),
                                                panelId:
                                                    'dispute-inspector-panel-release',
                                            },
                                            ...(showRefund
                                                ? [
                                                      {
                                                          id: 'refund' as const,
                                                          label: t(
                                                              'Refund review',
                                                          ),
                                                          panelId:
                                                              'dispute-inspector-panel-refund',
                                                      },
                                                  ]
                                                : []),
                                        ]}
                                        onChange={(tab) =>
                                            setCaseTab({ id: selected.id, tab })
                                        }
                                    />
                                )}
                                {selected.refund &&
                                showRefund &&
                                inspectorTab === 'refund' ? (
                                    <section
                                        id="dispute-inspector-panel-refund"
                                        role="tabpanel"
                                        aria-labelledby="dispute-inspector-tab-refund"
                                        className="fr-release-tabpanel"
                                    >
                                        <OrderRefundReview
                                            key={selected.id}
                                            base={base}
                                            caseId={selected.id}
                                            refund={selected.refund}
                                            finished={() => finish()}
                                        />
                                    </section>
                                ) : selected.release &&
                                  inspectorTab === 'release' ? (
                                    <section
                                        id="dispute-inspector-panel-release"
                                        role="tabpanel"
                                        aria-labelledby="dispute-inspector-tab-release"
                                        className="fr-release-tabpanel"
                                    >
                                        <OrderDisputeRelease
                                            key={selected.id}
                                            base={base}
                                            row={selected}
                                            release={selected.release}
                                            finished={() => finish()}
                                        />
                                    </section>
                                ) : (
                                    <section
                                        id="dispute-inspector-panel-facts"
                                        role={
                                            selected.release
                                                ? 'tabpanel'
                                                : undefined
                                        }
                                        aria-labelledby={
                                            selected.release
                                                ? 'dispute-inspector-tab-facts'
                                                : undefined
                                        }
                                        className={
                                            selected.release
                                                ? 'fr-release-tabpanel'
                                                : 'fr-case-facts'
                                        }
                                    >
                                        <dl className="fr-review-evidence">
                                            <div>
                                                <dt>{t('Invoice')}</dt>
                                                <dd>{selected.invoice}</dd>
                                            </div>
                                            <div>
                                                <dt>{t('Client account')}</dt>
                                                <dd>
                                                    {selected.account ?? '—'}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt>{t('Requested by')}</dt>
                                                <dd>{selected.requester}</dd>
                                            </div>
                                            <div>
                                                <dt>
                                                    {t('Independent reviewer')}
                                                </dt>
                                                <dd>{selected.reviewer}</dd>
                                            </div>
                                            <div>
                                                <dt>{t('Requested')}</dt>
                                                <dd>
                                                    {f.dateTime(
                                                        selected.requested,
                                                    )}
                                                </dd>
                                            </div>
                                            {selected.decided && (
                                                <div>
                                                    <dt>
                                                        {t('Decision date')}
                                                    </dt>
                                                    <dd>
                                                        {f.dateTime(
                                                            selected.decided,
                                                        )}
                                                    </dd>
                                                </div>
                                            )}
                                        </dl>
                                        <h3>
                                            {t('Evidence recorded at request')}
                                        </h3>
                                        <dl className="fr-review-evidence">
                                            <BillingFacts
                                                state={selected.observedState}
                                                received={
                                                    selected.observedReceived
                                                }
                                                currency={selected.currency}
                                                minorUnits={selected.minorUnits}
                                            />
                                        </dl>
                                        <h3>{t('Current verified billing')}</h3>
                                        <dl className="fr-review-evidence">
                                            <BillingFacts
                                                state={selected.currentState}
                                                received={
                                                    selected.currentReceived
                                                }
                                                currency={selected.currency}
                                                minorUnits={selected.minorUnits}
                                            />
                                        </dl>
                                        {selected.canReview && (
                                            <Button
                                                variant="primary"
                                                onClick={() =>
                                                    setReviewing(selected.id)
                                                }
                                            >
                                                <ClipboardCheck size={16} />
                                                {t('Review dispute')}
                                            </Button>
                                        )}
                                    </section>
                                )}
                            </>
                        ) : (
                            <p className="fr-review-help">
                                {t('Select a dispute to see its details.')}
                            </p>
                        )}
                    </Panel>
                </div>
            </div>
            {opening && (
                <OpenDispute
                    base={base}
                    close={() => setOpening(false)}
                    finished={(id) => finish(id)}
                />
            )}
            {reviewRow && (
                <ReviewDispute
                    base={base}
                    row={reviewRow}
                    close={() => setReviewing(null)}
                    finished={() => finish()}
                />
            )}
        </>
    );
}
