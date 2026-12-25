import { useEffect, useState, type FormEvent, type ReactNode } from 'react';
import {
    ArrowLeft,
    BookOpenCheck,
    CheckCircle2,
    Plus,
    ShieldCheck,
    X,
} from 'lucide-react';
import { Link } from '@inertiajs/react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { financeUrl } from './books';
import { AutomaticCheckoutPolicyPanel } from './AutomaticCheckoutPolicyPanel';
import '@Modules/Finance/resources/css/receiving-instructions.css';
import '@Modules/Finance/resources/css/order-income-mappings.css';

type Account = { id: number; code: string; name: string };
type Reviewer = { id: number; name: string };
type Choice = { id: number; reference: string; accountName: string };
type Activation = {
    id: number;
    versionId: number;
    treatment: string;
    rate: string;
    sourceReference: string;
    sourceRevision?: string;
    startsOn: string;
    endsOn: string;
    fiscalStart: string;
    fiscalEnd: string;
};
type Source = { titleEn: string; titleFr: string; offerCode: string };
type Order = Source & {
    id: number;
    reference: string;
    policyId: number;
    publication: string;
    origin: string;
    fulfilment: string;
    currency: string;
};
type Status = 'pending' | 'approved' | 'rejected' | 'revoked';
type Row = {
    id: number;
    version: number;
    legacy: boolean;
    sourceOrderId: number | null;
    orderReference: string | null;
    offerId: number | null;
    purchasePolicyId: number | null;
    publication: string | null;
    origin: string | null;
    fulfilment: string | null;
    currency: string;
    status: Status;
    receivable: Account | null;
    revenue: Account | null;
    tax: Account | null;
    activation: Activation | null;
    authorName: string;
    reviewerName: string;
    decidedAt: string | null;
    revokedAt: string | null;
    canReview: boolean;
    canRevoke: boolean;
};
type Page = {
    rows: Row[];
    next: number | null;
    currency: string;
    available: boolean;
};
type Options = {
    order: Order;
    activations: Activation[];
    selectedActivation: Activation | null;
    fingerprint: string | null;
    latest: number | null;
    blocked: boolean;
    requiresTax: boolean;
    reviewers: Reviewer[];
    receivableAccounts: Account[];
    revenueAccounts: Account[];
    taxAccounts: Account[];
};
type Review = {
    row: Row;
    source: Source | null;
    binding: string;
    canApprove: boolean;
};
const statusText = {
    pending: 'Awaiting review',
    approved: 'Approved',
    rejected: 'Rejected',
    revoked: 'Revoked',
} as const;
const originText = (origin: string | null) =>
    origin === 'digital'
        ? 'Digital order'
        : origin === 'training'
          ? 'Training order'
          : 'Staff request';
const fulfilmentText = (fulfilment: string | null) =>
    ({
        service: 'Service',
        software: 'Software',
        premium: 'Premium access',
        template: 'Template',
        generation: 'Generation',
    })[fulfilment ?? ''] ?? '—';
const treatmentText = (treatment: string) =>
    ({
        taxable: 'Taxable',
        zero_rated: 'Zero-rated',
        exempt: 'Exempt',
        out_of_scope: 'Out of scope',
    })[treatment] ?? treatment;
const accountText = (a: Account | null) => (a ? `${a.code} · ${a.name}` : '—');
async function request<T>(
    url: string,
    signal?: AbortSignal,
    body?: object,
): Promise<T> {
    const token = document.cookie
        .split('; ')
        .find((part) => part.startsWith('XSRF-TOKEN='));
    const response = await fetch(url, {
        method: body ? 'POST' : 'GET',
        signal,
        cache: 'no-store',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': decodeURIComponent(token?.slice(11) ?? ''),
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    if (!response.ok) {
        let message = '';
        if (response.status === 422) {
            const payload = (await response.json()) as {
                errors?: Record<string, string[]>;
            };
            message = Object.values(payload.errors ?? {})[0]?.[0] ?? '';
        }
        throw new Error(message);
    }
    return (await response.json()) as T;
}
function Dialog({
    title,
    close,
    busy,
    children,
}: {
    title: string;
    close: () => void;
    busy: boolean;
    children: ReactNode;
}) {
    const { t } = useT();
    return (
        <NativeModalFrame
            className="receiving-dialog"
            aria-label={title}
            onRequestClose={() => {
                if (!busy) close();
            }}
        >
            <header className="receiving-head">
                <h2 className="ew-modal-title">
                    <ShieldCheck size={18} aria-hidden="true" />
                    {title}
                </h2>
                <Button
                    variant="icon"
                    size="sm"
                    disabled={busy}
                    aria-label={t('Close')}
                    onClick={close}
                >
                    <X size={15} />
                </Button>
            </header>
            {children}
        </NativeModalFrame>
    );
}
function TaxFacts({
    activation,
    showActivation = true,
}: {
    activation: Activation | null;
    showActivation?: boolean;
}) {
    const { t } = useT(),
        f = useFormat();
    return activation ? (
        <dl className="receiving-review">
            {showActivation && (
                <>
                    {' '}
                    <dt>{t('Reviewed tax activation')}</dt>
                    <dd>
                        #{activation.id} ·{' '}
                        {t(treatmentText(activation.treatment))} ·{' '}
                        {f.decimal(activation.rate)}%
                    </dd>
                </>
            )}
            <dt>{t('Source reference')}</dt>
            <dd>
                {activation.sourceReference}
                {activation.sourceRevision && (
                    <> · {activation.sourceRevision}</>
                )}
            </dd>
            <dt>{t('Effective dates')}</dt>
            <dd>
                {f.date(activation.startsOn)} – {f.date(activation.endsOn)}
            </dd>
            <dt>{t('Fiscal year')}</dt>
            <dd>
                {f.date(activation.fiscalStart)} –{' '}
                {f.date(activation.fiscalEnd)}
            </dd>
        </dl>
    ) : (
        <p className="fw-notice" data-tone="warn">
            {t('No matching reviewed tax activation.')}
        </p>
    );
}
function PolicyFacts({ row, source }: { row: Row; source?: Source | null }) {
    const { t, locale } = useT();
    return (
        <>
            <dl className="receiving-review">
                <dt>{t('Accepted order')}</dt>
                <dd>
                    {row.orderReference ??
                        (row.sourceOrderId ? `#${row.sourceOrderId}` : '—')}
                    {source && (
                        <>
                            <br />
                            {locale === 'fr' ? source.titleFr : source.titleEn}
                        </>
                    )}
                </dd>
                <dt>{t('Commercial scope')}</dt>
                <dd>
                    {t(originText(row.origin))} ·{' '}
                    {t(fulfilmentText(row.fulfilment))} · {row.currency}
                    <br />
                    {t('Purchase policy')} #{row.purchasePolicyId ?? '—'} ·{' '}
                    {row.publication ?? '—'}
                </dd>
                <dt>{t('Receivable account')}</dt>
                <dd>{accountText(row.receivable)}</dd>
                <dt>{t('Operating income account')}</dt>
                <dd>{accountText(row.revenue)}</dd>
                <dt>{t('Tax liability account')}</dt>
                <dd>{accountText(row.tax)}</dd>
                <dt>{t('Requested by')}</dt>
                <dd>{row.authorName || '—'}</dd>
                <dt>{t('Independent reviewer')}</dt>
                <dd>{row.reviewerName || '—'}</dd>
            </dl>
            <TaxFacts activation={row.activation} />
        </>
    );
}
export function OrderIncomeMappings({
    base,
    entity,
}: {
    base: string;
    entity: number;
}) {
    const { t } = useT(),
        f = useFormat(),
        endpoint = base + '/order-income-policies';
    const [page, setPage] = useState<Page>();
    const [visited, setVisited] = useState([0]);
    const [refresh, setRefresh] = useState(0);
    const [problem, setProblem] = useState(false);
    const [checkoutMapping, setCheckoutMapping] = useState<number | null>(null);
    const [dialog, setDialog] = useState<
        'create' | { review: Row } | { revoke: Row }
    >();
    const before = visited[visited.length - 1] ?? 0;
    useEffect(() => {
        const abort = new AbortController();
        setProblem(false);
        setPage(undefined);
        void request<Page>(
            `${endpoint}?entity=${entity}${before ? '&before=' + before : ''}`,
            abort.signal,
        )
            .then((v) => {
                if (!abort.signal.aborted) setPage(v);
            })
            .catch(() => {
                if (!abort.signal.aborted) setProblem(true);
            });
        return () => abort.abort();
    }, [endpoint, entity, before, refresh]);
    const done = () => {
        setDialog(undefined);
        setVisited([0]);
        setRefresh((v) => v + 1);
    };
    return (
        <>
            <div className="fw-actions">
                <Link
                    className="v-button v-secondary v-size-sm"
                    href={financeUrl(base, entity, 'invoices')}
                >
                    <ArrowLeft size={15} />
                    {t('Back to invoices')}
                </Link>
            </div>
            <Panel
                title={
                    <span className="fw-actions">
                        <BookOpenCheck size={18} />
                        {t('Order income mappings')}
                    </span>
                }
                description={t(
                    'Choose the income, receivable and tax accounts for an accepted commercial scope.',
                )}
                actions={
                    <Button
                        variant="primary"
                        size="sm"
                        disabled={!page?.available}
                        onClick={() => setDialog('create')}
                    >
                        <Plus size={16} />
                        {t('New income mapping')}
                    </Button>
                }
            >
                <div className="fw-form">
                    {problem ? (
                        <p role="alert" className="fw-notice" data-tone="bad">
                            {t('Income mappings could not load.')}{' '}
                            <Button
                                size="sm"
                                onClick={() => setRefresh((v) => v + 1)}
                            >
                                {t('Try again')}
                            </Button>
                        </p>
                    ) : !page ? (
                        <p role="status" className="fw-empty">
                            {t('Loading…')}
                        </p>
                    ) : (
                        <>
                            {!page.available && (
                                <p className="fw-notice" data-tone="warn">
                                    {t(
                                        'Exact income mapping requires PostgreSQL and an active legal entity.',
                                    )}
                                </p>
                            )}
                            {page.rows.length ? (
                                <ul className="fw-list income-mapping-list">
                                    {page.rows.map((row) => (
                                        <li key={row.id}>
                                            <div>
                                                <strong>
                                                    {row.legacy
                                                        ? t(
                                                              'Legacy service mapping',
                                                          )
                                                        : (row.orderReference ??
                                                          (row.sourceOrderId
                                                              ? `#${row.sourceOrderId}`
                                                              : '—'))}
                                                </strong>
                                                <small>
                                                    {row.legacy
                                                        ? t('Read-only history')
                                                        : `${t(originText(row.origin))} · ${t(fulfilmentText(row.fulfilment))}`}{' '}
                                                    · {row.currency}
                                                </small>
                                                <small>
                                                    {t('Version')} {row.version}
                                                    {row.publication &&
                                                        ` · ${row.publication}`}
                                                </small>
                                            </div>
                                            <div>
                                                <p>
                                                    {t('Receivable account')}:{' '}
                                                    {accountText(
                                                        row.receivable,
                                                    )}
                                                </p>
                                                <p>
                                                    {t(
                                                        'Operating income account',
                                                    )}
                                                    : {accountText(row.revenue)}
                                                </p>
                                                {row.tax && (
                                                    <small>
                                                        {t(
                                                            'Tax liability account',
                                                        )}
                                                        : {accountText(row.tax)}
                                                    </small>
                                                )}
                                            </div>
                                            <div>
                                                {row.activation && (
                                                    <>
                                                        <p>
                                                            {t(
                                                                treatmentText(
                                                                    row
                                                                        .activation
                                                                        .treatment,
                                                                ),
                                                            )}{' '}
                                                            ·{' '}
                                                            {f.decimal(
                                                                row.activation
                                                                    .rate,
                                                            )}
                                                            %
                                                        </p>
                                                        <small>
                                                            {f.date(
                                                                row.activation
                                                                    .fiscalStart,
                                                            )}{' '}
                                                            –{' '}
                                                            {f.date(
                                                                row.activation
                                                                    .fiscalEnd,
                                                            )}
                                                        </small>
                                                    </>
                                                )}
                                                <small>
                                                    {t('Independent reviewer')}:{' '}
                                                    {row.reviewerName || '—'}
                                                </small>
                                            </div>
                                            <div className="fw-actions">
                                                <span
                                                    className="fw-chip"
                                                    data-tone={
                                                        row.status ===
                                                        'approved'
                                                            ? 'good'
                                                            : row.status ===
                                                                'pending'
                                                              ? 'warn'
                                                              : 'bad'
                                                    }
                                                >
                                                    {t(statusText[row.status])}
                                                </span>
                                                {(row.revokedAt ||
                                                    row.decidedAt) && (
                                                    <small>
                                                        {f.dateTime(
                                                            row.revokedAt ??
                                                                row.decidedAt ??
                                                                '',
                                                        )}
                                                    </small>
                                                )}
                                                {row.canReview && (
                                                    <Button
                                                        variant="primary"
                                                        size="sm"
                                                        onClick={() =>
                                                            setDialog({
                                                                review: row,
                                                            })
                                                        }
                                                    >
                                                        {t('Review')}
                                                    </Button>
                                                )}
                                                {row.status === 'approved' &&
                                                    (row.origin === 'digital' ||
                                                        row.origin ===
                                                            'training') &&
                                                    !row.legacy && (
                                                        <Button
                                                            size="sm"
                                                            onClick={() =>
                                                                setCheckoutMapping(
                                                                    row.id,
                                                                )
                                                            }
                                                        >
                                                            {t(
                                                                'Configure automatic checkout',
                                                            )}
                                                        </Button>
                                                    )}
                                                {row.canRevoke && (
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            setDialog({
                                                                revoke: row,
                                                            })
                                                        }
                                                    >
                                                        {t('Revoke')}
                                                    </Button>
                                                )}
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <p className="fw-empty">
                                    {t('No income mappings configured.')}
                                </p>
                            )}
                            {(visited.length > 1 || page.next !== null) && (
                                <div className="fw-actions">
                                    <Button
                                        size="sm"
                                        disabled={visited.length === 1}
                                        onClick={() =>
                                            setVisited((v) => v.slice(0, -1))
                                        }
                                    >
                                        {t('Previous')}
                                    </Button>
                                    <Button
                                        size="sm"
                                        disabled={page.next === null}
                                        onClick={() => {
                                            if (page.next !== null)
                                                setVisited((v) => [
                                                    ...v,
                                                    page.next!,
                                                ]);
                                        }}
                                    >
                                        {t('Next')}
                                    </Button>
                                </div>
                            )}
                        </>
                    )}
                    <p className="fw-empty">
                        {t(
                            'Approval does not issue an invoice, post a journal or activate payments.',
                        )}
                    </p>
                </div>
                {dialog === 'create' && (
                    <CreateMapping
                        endpoint={endpoint}
                        entity={entity}
                        close={() => setDialog(undefined)}
                        done={done}
                    />
                )}
                {dialog && dialog !== 'create' && 'review' in dialog && (
                    <ReviewMapping
                        endpoint={endpoint}
                        entity={entity}
                        row={dialog.review}
                        close={() => setDialog(undefined)}
                        done={done}
                    />
                )}
                {dialog && dialog !== 'create' && 'revoke' in dialog && (
                    <RevokeMapping
                        endpoint={endpoint}
                        entity={entity}
                        row={dialog.revoke}
                        close={() => setDialog(undefined)}
                        done={done}
                    />
                )}
            </Panel>
            <AutomaticCheckoutPolicyPanel
                base={base}
                entity={entity}
                mapping={checkoutMapping}
                clearMapping={() => setCheckoutMapping(null)}
            />
        </>
    );
}
function CreateMapping({
    endpoint,
    entity,
    close,
    done,
}: {
    endpoint: string;
    entity: number;
    close: () => void;
    done: () => void;
}) {
    const { t, locale } = useT(),
        f = useFormat();
    const [orderSearch, setOrderSearch] = useState(''),
        [orderChoices, setOrderChoices] = useState<Choice[]>([]),
        [orderPending, setOrderPending] = useState(true),
        [order, setOrder] = useState<Choice>();
    const [activation, setActivation] = useState<number>();
    const [options, setOptions] = useState<Options>();
    const [pinned, setPinned] = useState<Options>();
    const [accountSearch, setAccountSearch] = useState(''),
        [reviewerSearch, setReviewerSearch] = useState('');
    const [receivable, setReceivable] = useState<Account>(),
        [revenue, setRevenue] = useState<Account>(),
        [tax, setTax] = useState<Account>(),
        [reviewer, setReviewer] = useState<Reviewer>();
    const [loading, setLoading] = useState(false),
        [busy, setBusy] = useState(false),
        [problem, setProblem] = useState(''),
        [discard, setDiscard] = useState(false);
    useEffect(() => {
        const abort = new AbortController();
        setOrderPending(true);
        const timer = setTimeout(() => {
            const q = new URLSearchParams({
                entity: String(entity),
                search: orderSearch,
            });
            void request<{ orders: Choice[] }>(
                endpoint + '/orders?' + q,
                abort.signal,
            )
                .then((v) => {
                    if (!abort.signal.aborted) {
                        setOrderChoices(v.orders);
                        setOrderPending(false);
                    }
                })
                .catch(() => {
                    if (!abort.signal.aborted) {
                        setOrderPending(false);
                        setProblem(t('Income mappings could not load.'));
                    }
                });
        }, 150);
        return () => {
            clearTimeout(timer);
            abort.abort();
        };
    }, [endpoint, entity, orderSearch, t]);
    useEffect(() => {
        if (!order) return;
        const abort = new AbortController();
        setLoading(true);
        const timer = setTimeout(() => {
            const q = new URLSearchParams({
                entity: String(entity),
                account_search: accountSearch,
                reviewer_search: reviewerSearch,
            });
            if (activation) q.set('activation', String(activation));
            void request<Options>(
                `${endpoint}/orders/${order.id}/options?${q}`,
                abort.signal,
            )
                .then((v) => {
                    if (!abort.signal.aborted) {
                        setOptions(v);
                        if (v.selectedActivation) setPinned((old) => old ?? v);
                        setLoading(false);
                    }
                })
                .catch(() => {
                    if (!abort.signal.aborted) {
                        setLoading(false);
                        setProblem(t('Income mappings could not load.'));
                    }
                });
        }, 150);
        return () => {
            clearTimeout(timer);
            abort.abort();
        };
    }, [endpoint, entity, order, activation, accountSearch, reviewerSearch, t]);
    function resetSelection() {
        setPinned(undefined);
        setReceivable(undefined);
        setRevenue(undefined);
        setTax(undefined);
        setReviewer(undefined);
        setAccountSearch('');
        setReviewerSearch('');
        setProblem('');
    }
    const changeOrder = (v: string) => {
        setOrder(chosenOptions.find((o) => o.id === Number(v)));
        setActivation(undefined);
        setOptions(undefined);
        resetSelection();
    };
    const changeActivation = (v: string) => {
        setActivation(Number(v) || undefined);
        resetSelection();
    };
    const stale =
        !!pinned &&
        !!options &&
        (pinned.fingerprint !== options.fingerprint ||
            pinned.latest !== options.latest);
    const chosenOptions = [...orderChoices];
    if (order && !chosenOptions.some((o) => o.id === order.id))
        chosenOptions.push(order);
    const keep = <T extends { id: number }>(arr: T[], value?: T): T[] =>
        value && !arr.some((a) => a.id === value.id) ? [...arr, value] : arr;
    const revenues = keep(options?.revenueAccounts ?? [], revenue),
        reviewers = keep(options?.reviewers ?? [], reviewer);
    const requestClose = () => {
        if (busy) return;
        if (order) setDiscard(true);
        else close();
    };
    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (
            !order ||
            !activation ||
            !pinned?.fingerprint ||
            !receivable ||
            !revenue ||
            !reviewer ||
            pinned.blocked ||
            stale ||
            loading ||
            busy ||
            (pinned.requiresTax && !tax)
        )
            return;
        setBusy(true);
        setProblem('');
        try {
            await request(endpoint, undefined, {
                entity,
                order_id: order.id,
                activation_id: activation,
                receivable_account_id: receivable.id,
                revenue_account_id: revenue.id,
                tax_account_id: tax?.id ?? null,
                reviewer_id: reviewer.id,
                expected_latest: pinned.latest,
                context_fingerprint: pinned.fingerprint,
            });
            done();
        } catch (error) {
            setProblem(
                error instanceof Error && error.message
                    ? error.message
                    : t('Income mapping could not be saved.'),
            );
        } finally {
            setBusy(false);
        }
    }
    return (
        <Dialog
            title={t('New income mapping')}
            close={requestClose}
            busy={busy}
        >
            <form
                className="fw-form receiving-body income-mapping-form"
                onSubmit={submit}
            >
                {discard ? (
                    <>
                        <p className="fw-notice">
                            {t('Discard unsaved changes?')}
                        </p>
                        <footer className="receiving-footer">
                            <Button onClick={() => setDiscard(false)}>
                                {t('Keep editing')}
                            </Button>
                            <Button variant="danger" onClick={close}>
                                {t('Discard')}
                            </Button>
                        </footer>
                    </>
                ) : (
                    <>
                        <label className="fw-field">
                            <span>{t('Accepted order')}</span>
                            <Combobox
                                required
                                label={t('Accepted order')}
                                value={order?.id ?? ''}
                                disabled={busy}
                                options={chosenOptions.map((o) => ({
                                    value: o.id,
                                    label: o.reference + ' · ' + o.accountName,
                                }))}
                                onChange={changeOrder}
                                remote={{
                                    onSearch: setOrderSearch,
                                    pending: orderPending,
                                    emptyText: t('No accepted orders found.'),
                                }}
                            />
                        </label>
                        {order && !options && loading && (
                            <p role="status" className="fw-empty">
                                {t('Loading…')}
                            </p>
                        )}
                        {options && (
                            <>
                                <dl className="receiving-review">
                                    <dt>{t('Commercial scope')}</dt>
                                    <dd>
                                        {locale === 'fr'
                                            ? options.order.titleFr
                                            : options.order.titleEn}
                                        <br />
                                        {t(
                                            originText(options.order.origin),
                                        )} ·{' '}
                                        {t(
                                            fulfilmentText(
                                                options.order.fulfilment,
                                            ),
                                        )}{' '}
                                        · {options.order.currency}
                                    </dd>
                                    <dt>{t('Purchase policy')}</dt>
                                    <dd>
                                        #{options.order.policyId} ·{' '}
                                        {options.order.publication}
                                    </dd>
                                </dl>
                                {!options.activations.length ? (
                                    <p className="fw-notice" data-tone="warn">
                                        {t(
                                            'No matching reviewed tax activation.',
                                        )}
                                    </p>
                                ) : (
                                    <label className="fw-field">
                                        <span>
                                            {t('Reviewed tax activation')}
                                        </span>
                                        <Combobox
                                            required
                                            label={t('Reviewed tax activation')}
                                            value={activation ?? ''}
                                            disabled={busy}
                                            options={options.activations.map(
                                                (a) => ({
                                                    value: a.id,
                                                    label: `#${a.id} · ${t(treatmentText(a.treatment))} ${f.decimal(a.rate)}%`,
                                                }),
                                            )}
                                            onChange={changeActivation}
                                        />
                                    </label>
                                )}
                                {pinned?.selectedActivation && (
                                    <>
                                        <TaxFacts
                                            activation={
                                                pinned.selectedActivation
                                            }
                                            showActivation={false}
                                        />
                                        {pinned.blocked && (
                                            <p
                                                className="fw-notice"
                                                data-tone="warn"
                                            >
                                                {t(
                                                    'The current mapping is pending or approved. Choose another scope or revoke the approved mapping first.',
                                                )}
                                            </p>
                                        )}
                                        {stale && (
                                            <p
                                                role="alert"
                                                className="fw-notice"
                                                data-tone="warn"
                                            >
                                                {t(
                                                    'The accepted order or reviewed tax policy has changed. Choose the current mapping.',
                                                )}
                                            </p>
                                        )}
                                        <div className="income-mapping-fields">
                                            <label className="fw-field">
                                                <span>
                                                    {t('Receivable account')}
                                                </span>
                                                <Combobox
                                                    required
                                                    label={t(
                                                        'Receivable account',
                                                    )}
                                                    value={receivable?.id ?? ''}
                                                    options={keep(
                                                        options.receivableAccounts,
                                                        receivable,
                                                    ).map((a) => ({
                                                        value: a.id,
                                                        label: accountText(a),
                                                    }))}
                                                    disabled={
                                                        busy || pinned.blocked
                                                    }
                                                    onChange={(v) =>
                                                        setReceivable(
                                                            options.receivableAccounts.find(
                                                                (a) =>
                                                                    a.id ===
                                                                    Number(v),
                                                            ),
                                                        )
                                                    }
                                                />
                                            </label>
                                            <label className="fw-field">
                                                <span>
                                                    {t(
                                                        'Operating income account',
                                                    )}
                                                </span>
                                                <Combobox
                                                    required
                                                    label={t(
                                                        'Operating income account',
                                                    )}
                                                    value={revenue?.id ?? ''}
                                                    disabled={
                                                        busy || pinned.blocked
                                                    }
                                                    options={revenues.map(
                                                        (a) => ({
                                                            value: a.id,
                                                            label: accountText(
                                                                a,
                                                            ),
                                                        }),
                                                    )}
                                                    onChange={(v) =>
                                                        setRevenue(
                                                            revenues.find(
                                                                (a) =>
                                                                    a.id ===
                                                                    Number(v),
                                                            ),
                                                        )
                                                    }
                                                    remote={{
                                                        onSearch:
                                                            setAccountSearch,
                                                        pending: loading,
                                                        emptyText: t(
                                                            'No eligible income accounts.',
                                                        ),
                                                    }}
                                                />
                                            </label>
                                            <label className="fw-field">
                                                <span>
                                                    {t('Tax liability account')}
                                                </span>
                                                <Combobox
                                                    required={
                                                        pinned.requiresTax
                                                    }
                                                    label={t(
                                                        'Tax liability account',
                                                    )}
                                                    value={tax?.id ?? ''}
                                                    disabled={
                                                        busy || pinned.blocked
                                                    }
                                                    options={[
                                                        ...(!pinned.requiresTax
                                                            ? [
                                                                  {
                                                                      value: '',
                                                                      label: t(
                                                                          'No tax account',
                                                                      ),
                                                                  },
                                                              ]
                                                            : []),
                                                        ...keep(
                                                            options.taxAccounts,
                                                            tax,
                                                        ).map((a) => ({
                                                            value: String(a.id),
                                                            label: accountText(
                                                                a,
                                                            ),
                                                        })),
                                                    ]}
                                                    onChange={(v) =>
                                                        setTax(
                                                            options.taxAccounts.find(
                                                                (a) =>
                                                                    a.id ===
                                                                    Number(v),
                                                            ),
                                                        )
                                                    }
                                                />
                                            </label>
                                            <label className="fw-field">
                                                <span>
                                                    {t('Independent reviewer')}
                                                </span>
                                                <Combobox
                                                    required
                                                    label={t(
                                                        'Independent reviewer',
                                                    )}
                                                    value={reviewer?.id ?? ''}
                                                    disabled={
                                                        busy || pinned.blocked
                                                    }
                                                    options={reviewers.map(
                                                        (r) => ({
                                                            value: r.id,
                                                            label: r.name,
                                                        }),
                                                    )}
                                                    remote={{
                                                        onSearch:
                                                            setReviewerSearch,
                                                        pending: loading,
                                                        emptyText: t(
                                                            'An independent access manager is required.',
                                                        ),
                                                    }}
                                                    onChange={(v) =>
                                                        setReviewer(
                                                            reviewers.find(
                                                                (r) =>
                                                                    r.id ===
                                                                    Number(v),
                                                            ),
                                                        )
                                                    }
                                                />
                                            </label>
                                        </div>
                                    </>
                                )}
                            </>
                        )}
                        {problem && (
                            <p
                                role="alert"
                                className="fw-notice"
                                data-tone="bad"
                            >
                                {problem}
                            </p>
                        )}
                        <p className="fw-empty">
                            {t(
                                'Approval does not issue an invoice, post a journal or activate payments.',
                            )}
                        </p>
                        <footer className="receiving-footer">
                            <Button disabled={busy} onClick={requestClose}>
                                {t('Cancel')}
                            </Button>
                            <Button
                                type="submit"
                                variant="primary"
                                loading={busy}
                                disabled={
                                    !order ||
                                    !activation ||
                                    !pinned?.fingerprint ||
                                    pinned.blocked ||
                                    stale ||
                                    loading ||
                                    !receivable ||
                                    !revenue ||
                                    !reviewer ||
                                    (pinned.requiresTax && !tax)
                                }
                            >
                                {t('Submit for review')}
                            </Button>
                        </footer>
                    </>
                )}
            </form>
        </Dialog>
    );
}
function ReviewMapping({
    endpoint,
    entity,
    row,
    close,
    done,
}: {
    endpoint: string;
    entity: number;
    row: Row;
    close: () => void;
    done: () => void;
}) {
    const { t } = useT(),
        [review, setReview] = useState<Review>(),
        [problem, setProblem] = useState(''),
        [busy, setBusy] = useState(false);
    useEffect(() => {
        const abort = new AbortController();
        void request<Review>(
            `${endpoint}/${row.id}/review?entity=${entity}`,
            abort.signal,
        )
            .then((v) => {
                if (!abort.signal.aborted) setReview(v);
            })
            .catch(() => {
                if (!abort.signal.aborted)
                    setProblem(t('Income mappings could not load.'));
            });
        return () => abort.abort();
    }, [endpoint, row.id, entity, t]);
    async function decide(decision: 'approved' | 'rejected') {
        if (!review || busy || (decision === 'approved' && !review.canApprove))
            return;
        setBusy(true);
        try {
            await request(`${endpoint}/${row.id}/decide`, undefined, {
                entity,
                binding: review.binding,
                decision,
            });
            done();
        } catch (error) {
            setProblem(
                error instanceof Error && error.message
                    ? error.message
                    : t('Income mapping could not be saved.'),
            );
        } finally {
            setBusy(false);
        }
    }
    return (
        <Dialog title={t('Review income mapping')} close={close} busy={busy}>
            <div className="fw-form receiving-body income-mapping-form">
                {review ? (
                    <>
                        <PolicyFacts row={review.row} source={review.source} />
                        {!review.canApprove ? (
                            <p className="fw-notice" data-tone="warn">
                                {t(
                                    'Mapping evidence has changed. Approval is unavailable; you may reject this request.',
                                )}
                            </p>
                        ) : (
                            <p className="fw-notice">
                                {t(
                                    'Approval does not issue an invoice, post a journal or activate payments.',
                                )}
                            </p>
                        )}
                    </>
                ) : (
                    !problem && <p role="status">{t('Loading…')}</p>
                )}
                {problem && (
                    <p role="alert" className="fw-notice" data-tone="bad">
                        {problem}
                    </p>
                )}
                <footer className="receiving-footer">
                    <Button
                        data-dialog-initial-focus
                        disabled={busy}
                        onClick={close}
                    >
                        {t('Cancel')}
                    </Button>
                    <Button
                        variant="danger"
                        disabled={!review || busy}
                        onClick={() => void decide('rejected')}
                    >
                        {t('Reject')}
                    </Button>
                    <Button
                        variant="primary"
                        loading={busy}
                        disabled={!review?.canApprove}
                        onClick={() => void decide('approved')}
                    >
                        <CheckCircle2 size={15} />
                        {t('Approve')}
                    </Button>
                </footer>
            </div>
        </Dialog>
    );
}
function RevokeMapping({
    endpoint,
    entity,
    row,
    close,
    done,
}: {
    endpoint: string;
    entity: number;
    row: Row;
    close: () => void;
    done: () => void;
}) {
    const { t } = useT(),
        [busy, setBusy] = useState(false),
        [problem, setProblem] = useState('');
    async function revoke() {
        setBusy(true);
        try {
            await request(`${endpoint}/${row.id}/revoke`, undefined, {
                entity,
            });
            done();
        } catch (error) {
            setProblem(
                error instanceof Error && error.message
                    ? error.message
                    : t('Income mapping could not be saved.'),
            );
        } finally {
            setBusy(false);
        }
    }
    return (
        <Dialog title={t('Revoke income mapping')} close={close} busy={busy}>
            <div className="fw-form receiving-body income-mapping-form">
                <PolicyFacts row={row} />
                <p className="fw-notice" data-tone="warn">
                    {t(
                        'Revocation prevents future use of this mapping but preserves recorded financial history.',
                    )}
                </p>
                {problem && (
                    <p className="fw-notice" data-tone="bad" role="alert">
                        {problem}
                    </p>
                )}
                <footer className="receiving-footer">
                    <Button
                        data-dialog-initial-focus
                        disabled={busy}
                        onClick={close}
                    >
                        {t('Cancel')}
                    </Button>
                    <Button
                        variant="danger"
                        loading={busy}
                        onClick={() => void revoke()}
                    >
                        {t('Revoke')}
                    </Button>
                </footer>
            </div>
        </Dialog>
    );
}
