import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import {
    Check,
    ClipboardCheck,
    FileText,
    Plus,
    ShoppingCart,
    ShieldAlert,
    ShieldCheck,
    Wallet,
    X,
} from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { TabList } from '@/components/design-system/TabList';
import {
    DataTable,
    type DataServerState,
} from '@/components/design-system/DataTable';
import { tableVisit } from '@/components/design-system/tableVisit';
import { Combobox } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { HelpTip } from '@/components/design-system/HelpTip';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import '@Modules/Sales/resources/css/orders.css';

type Row = {
    id: number;
    reference: string;
    account_name: string;
    offer_name: string;
    offer_fr: string;
    status: string;
    origin: 'fixed_request' | 'digital' | 'training';
    currency: string;
    minor_units: number;
    total: string;
    created: string;
};
type Detail = Row & {
    revision: number;
    net: string;
    tax: string;
    tax_rate: string;
    tax_policy: string;
    scope_en: string;
    scope_fr: string;
    terms_en: string;
    terms_fr: string;
    terms_version: string;
    confirmed_at: string | null;
    accepted_at: string | null;
    buyer_accepted_on: string | null;
    acceptance_reference: string | null;
    source_request?: { enquiry_id: number; lead_key: string } | null;
    cancelled_at: string | null;
    cancellation_reason: string | null;
    collection: {
        billing: {
            state: 'collectible' | 'settled';
            verifiedReceived: string;
            remaining: string;
        } | null;
        holds: { activeCount: number; revision: number } | null;
    } | null;
};
type Option = {
    id: number;
    code: string;
    title_en: string;
    title_fr: string;
    currency: string;
    minor_units: number;
    total: string;
};
type Options = { accounts: { id: number; name: string }[]; offers: Option[] };
type OrderOperations = Record<
    'create' | 'confirm' | 'accept' | 'cancel' | 'export',
    boolean
>;
type Props = {
    organization: { slug: string; name: string };
    today: string;
    orderOperations: OrderOperations;
    table: { rows: Row[]; serverState: DataServerState };
    selected: Detail | null;
    counts: Record<string, number>;
};

const statuses = [
    ['requested', 'Requested'],
    ['confirmed', 'Confirmed'],
    ['accepted', 'Accepted'],
    ['cancelled', 'Cancelled'],
] as const;
const originLabel = (origin: string) =>
    origin === 'digital'
        ? 'Digital order'
        : origin === 'training'
          ? 'Training order'
          : 'Staff request';
const statusLabel = (status: string) =>
    statuses.find(([code]) => code === status)?.[1] ?? status;

function OrderStatus({ status }: { status: string }) {
    const { t } = useT();
    return (
        <span className="sales-order-status" data-status={status}>
            {t(statusLabel(status))}
        </span>
    );
}

function CreateOrder({ base, close }: { base: string; close: () => void }) {
    const { t, locale } = useT();
    const f = useFormat();
    const [requestId] = useState(() => crypto.randomUUID());
    const [accountSearch, setAccountSearch] = useState('');
    const [offerSearch, setOfferSearch] = useState('');
    const [options, setOptions] = useState<Options>({
        accounts: [],
        offers: [],
    });
    const [loading, setLoading] = useState(true);
    const [failure, setFailure] = useState(false);
    const [account, setAccount] = useState<Options['accounts'][number] | null>(
        null,
    );
    const [offer, setOffer] = useState<Option | null>(null);
    const form = useForm({
        account_id: '',
        offer_code: '',
        currency: '',
        policy_id: '',
        request_id: requestId,
    });
    const accountChoices =
        account && !options.accounts.some((item) => item.id === account.id)
            ? [account, ...options.accounts]
            : options.accounts;
    const offerChoices =
        offer && !options.offers.some((item) => item.id === offer.id)
            ? [offer, ...options.offers]
            : options.offers;
    useEffect(() => {
        const controller = new AbortController();
        const timer = setTimeout(() => {
            setLoading(true);
            setFailure(false);
            const query = new URLSearchParams({
                account_search: accountSearch,
                offer_search: offerSearch,
            });
            void fetch(`${base}/options?${query}`, {
                signal: controller.signal,
                headers: { Accept: 'application/json' },
            })
                .then((response) => {
                    if (!response.ok) throw new Error('Options unavailable');
                    return response.json() as Promise<Options>;
                })
                .then((result) => {
                    if (!controller.signal.aborted) {
                        setOptions(result);
                        setLoading(false);
                    }
                })
                .catch(() => {
                    if (!controller.signal.aborted) {
                        setFailure(true);
                        setLoading(false);
                    }
                });
        }, 250);
        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [base, accountSearch, offerSearch]);

    return (
        <Panel
            className="sales-order-panel"
            title={t('New order')}
            actions={
                <Button variant="icon" aria-label={t('Close')} onClick={close}>
                    <X size={16} />
                </Button>
            }
        >
            <form
                className="sales-order-fields"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(base, { onSuccess: close });
                }}
            >
                <span>{t('Client account')}</span>
                <Combobox
                    label={t('Client account')}
                    value={form.data.account_id}
                    options={accountChoices.map((a) => ({
                        value: String(a.id),
                        label: a.name,
                    }))}
                    remote={{
                        onSearch: setAccountSearch,
                        pending: loading,
                        emptyText: t(
                            failure
                                ? 'Options could not be loaded. Change your search to retry.'
                                : 'No matching accounts',
                        ),
                    }}
                    onChange={(value) => {
                        setAccount(
                            accountChoices.find(
                                (a) => String(a.id) === value,
                            ) ?? null,
                        );
                        form.setData('account_id', value);
                    }}
                    required
                />
                <span>{t('Approved package')}</span>
                <Combobox
                    label={t('Approved package')}
                    value={form.data.policy_id}
                    options={offerChoices.map((o) => ({
                        value: String(o.id),
                        label: locale.startsWith('fr')
                            ? o.title_fr
                            : o.title_en,
                    }))}
                    remote={{
                        onSearch: setOfferSearch,
                        pending: loading,
                        emptyText: t(
                            failure
                                ? 'Options could not be loaded. Change your search to retry.'
                                : 'No approved packages match.',
                        ),
                    }}
                    onChange={(value) => {
                        const selected =
                            offerChoices.find((o) => String(o.id) === value) ??
                            null;
                        setOffer(selected);
                        form.setData((data) => ({
                            ...data,
                            policy_id: value,
                            offer_code: selected?.code ?? '',
                            currency: selected?.currency ?? '',
                        }));
                    }}
                    required
                />
                {loading ? (
                    <small>{t('Loading…')}</small>
                ) : failure ? (
                    <small role="alert">
                        {t(
                            'Options could not be loaded. Change your search to retry.',
                        )}
                    </small>
                ) : options.offers.length === 0 ? (
                    <small>{t('No approved packages match.')}</small>
                ) : null}
                {offer && (
                    <dl className="sales-order-values">
                        <div>
                            <dt>{t('Total')}</dt>
                            <dd>
                                {f.money(
                                    offer.total,
                                    offer.currency,
                                    offer.minor_units,
                                )}
                            </dd>
                        </div>
                    </dl>
                )}
                {Object.entries(form.errors).map(([key, message]) => (
                    <small key={key} role="alert">
                        {message}
                    </small>
                ))}
                <div className="sales-order-actions">
                    <Button variant="secondary" onClick={close}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        variant="primary"
                        type="submit"
                        loading={form.processing}
                        disabled={!form.data.account_id || !offer || loading}
                    >
                        {t('Create order request')}
                    </Button>
                </div>
            </form>
        </Panel>
    );
}

function OrderCollection({ order }: { order: Detail }) {
    const { t } = useT();
    const f = useFormat();
    const billing = order.collection?.billing ?? null;
    const holds = order.collection?.holds ?? null;
    const holdState =
        holds === null ? 'unknown' : holds.activeCount > 0 ? 'held' : 'clear';
    return (
        <div className="sales-order-collection">
            <section className="sales-order-collection-card">
                <header>
                    <span className="sales-order-heading">
                        <span className="v-icon-tile is-sm">
                            <Wallet size={17} />
                        </span>
                        <strong>{t('Verified collection')}</strong>
                    </span>
                    <span
                        className="sales-order-fact-chip"
                        data-tone={
                            billing?.state === 'settled' ? 'good' : 'neutral'
                        }
                    >
                        {t(
                            billing?.state === 'settled'
                                ? 'Verified settled'
                                : billing?.state === 'collectible'
                                  ? 'Collectible'
                                  : 'Billing unavailable',
                        )}
                    </span>
                </header>
                <dl className="sales-order-values">
                    <div>
                        <dt>{t('Verified received')}</dt>
                        <dd>
                            {billing
                                ? f.money(
                                      billing.verifiedReceived,
                                      order.currency,
                                      order.minor_units,
                                  )
                                : t('Unavailable')}
                        </dd>
                    </div>
                    <div className="sales-order-total">
                        <dt>{t('Remaining balance')}</dt>
                        <dd>
                            {billing
                                ? f.money(
                                      billing.remaining,
                                      order.currency,
                                      order.minor_units,
                                  )
                                : t('Unavailable')}
                        </dd>
                    </div>
                </dl>
                {!billing && (
                    <p>
                        {t(
                            'Current billing evidence is unavailable. No payment status is implied.',
                        )}
                    </p>
                )}
            </section>
            <section className="sales-order-collection-card">
                <header>
                    <span className="sales-order-heading">
                        <span className="v-icon-tile is-sm">
                            {holdState === 'clear' ? (
                                <ShieldCheck size={17} />
                            ) : (
                                <ShieldAlert size={17} />
                            )}
                        </span>
                        <strong>{t('Access holds')}</strong>
                    </span>
                    <span
                        className="sales-order-fact-chip"
                        data-tone={
                            holdState === 'held'
                                ? 'warning'
                                : holdState === 'clear'
                                  ? 'good'
                                  : 'neutral'
                        }
                    >
                        {t(
                            holdState === 'held'
                                ? 'Active case holds'
                                : holdState === 'clear'
                                  ? 'No active case holds'
                                  : 'Hold status unavailable',
                        )}
                    </span>
                </header>
                <dl className="sales-order-values">
                    <div>
                        <dt>{t('Active case holds on order')}</dt>
                        <dd>
                            {holds === null
                                ? t('Unavailable')
                                : f.number(holds.activeCount)}
                        </dd>
                    </div>
                </dl>
                <p>
                    {t(
                        'Hold status is separate from collection and delivery eligibility.',
                    )}
                </p>
            </section>
            <small className="sales-order-collection-help">
                <HelpTip label={t('Collection and access holds')}>
                    {t(
                        'Acceptance, verified collection and access are independent. A cleared hold does not authorize delivery.',
                    )}
                </HelpTip>
                {t(
                    'Acceptance, verified collection and access are independent.',
                )}
            </small>
        </div>
    );
}

function OrderDetail({
    base,
    order,
    today,
    orderOperations,
}: {
    base: string;
    order: Detail;
    today: string;
    orderOperations: OrderOperations;
}) {
    const { t, locale } = useT();
    const f = useFormat();
    const [action, setAction] = useState<'accept' | 'cancel' | null>(null);
    const [tab, setTab] = useState<'terms' | 'collection'>('terms');
    const review = useForm({
        revision: order.revision,
        buyer_accepted_on: today,
        acceptance_reference: '',
        reason: '',
    });
    const endpoint = `${base}/${order.id}`;
    const french = locale.startsWith('fr');
    return (
        <Panel
            className="sales-order-panel"
            title={
                <span className="sales-order-heading">
                    <FileText size={18} />
                    {order.reference}
                </span>
            }
            actions={<OrderStatus status={order.status} />}
        >
            <div className="sales-order-fields">
                <div>
                    <strong>
                        {french ? order.offer_fr : order.offer_name}
                    </strong>
                    <p>
                        {order.account_name} · {t(originLabel(order.origin))}
                    </p>
                    {order.source_request && (
                        <Link
                            className="v-button v-secondary v-size-sm"
                            href={
                                base.replace(/\/orders$/, '') +
                                '?open=' +
                                order.source_request.lead_key
                            }
                        >
                            {t('View source request')}
                        </Link>
                    )}
                </div>
                <dl className="sales-order-values">
                    <div>
                        <dt>{t('Price before tax')}</dt>
                        <dd>
                            {f.money(
                                order.net,
                                order.currency,
                                order.minor_units,
                            )}
                        </dd>
                    </div>
                    <div>
                        <dt>{t('Tax')}</dt>
                        <dd>
                            {f.money(
                                order.tax,
                                order.currency,
                                order.minor_units,
                            )}
                        </dd>
                    </div>
                    <div className="sales-order-total">
                        <dt>{t('Total')}</dt>
                        <dd>
                            {f.money(
                                order.total,
                                order.currency,
                                order.minor_units,
                            )}
                        </dd>
                    </div>
                </dl>
                {order.collection && (
                    <TabList
                        id="sales-order-detail"
                        label={t('Order details')}
                        attached
                        value={tab}
                        items={[
                            {
                                id: 'terms',
                                label: t('Terms'),
                                panelId: 'sales-order-detail-panel-terms',
                            },
                            {
                                id: 'collection',
                                label: t('Collection and access holds'),
                                panelId: 'sales-order-detail-panel-collection',
                            },
                        ]}
                        onChange={setTab}
                    />
                )}
                {order.collection && tab === 'collection' ? (
                    <section
                        className="sales-order-tabpanel"
                        id="sales-order-detail-panel-collection"
                        role="tabpanel"
                        aria-labelledby="sales-order-detail-tab-collection"
                    >
                        <OrderCollection order={order} />
                    </section>
                ) : (
                    <section
                        id="sales-order-detail-panel-terms"
                        role={order.collection ? 'tabpanel' : undefined}
                        aria-labelledby={
                            order.collection
                                ? 'sales-order-detail-tab-terms'
                                : undefined
                        }
                        className={
                            order.collection
                                ? 'sales-order-tabpanel'
                                : 'sales-order-fields'
                        }
                    >
                        <div className="sales-order-text">
                            <strong>{t('Scope')}</strong>
                            <p>{french ? order.scope_fr : order.scope_en}</p>
                        </div>
                        <div className="sales-order-text">
                            <strong>{t('Terms')}</strong>
                            <p>{french ? order.terms_fr : order.terms_en}</p>
                            <small>
                                {t('Terms version')}: {order.terms_version}
                            </small>
                        </div>
                        <dl className="sales-order-values">
                            <div>
                                <dt>
                                    {t(
                                        order.origin !== 'fixed_request'
                                            ? 'Order placed'
                                            : 'Requested',
                                    )}
                                </dt>
                                <dd>{f.dateTime(order.created)}</dd>
                            </div>
                            {order.confirmed_at && (
                                <div>
                                    <dt>{t('Confirmed')}</dt>
                                    <dd>{f.dateTime(order.confirmed_at)}</dd>
                                </div>
                            )}
                            {order.buyer_accepted_on && (
                                <div>
                                    <dt>{t('Buyer acceptance date')}</dt>
                                    <dd>{f.date(order.buyer_accepted_on)}</dd>
                                </div>
                            )}
                            {order.acceptance_reference && (
                                <div>
                                    <dt>{t('Acceptance reference')}</dt>
                                    <dd>{order.acceptance_reference}</dd>
                                </div>
                            )}
                            {order.cancelled_at && (
                                <div>
                                    <dt>{t('Cancelled')}</dt>
                                    <dd>{f.dateTime(order.cancelled_at)}</dd>
                                </div>
                            )}
                            {order.cancellation_reason && (
                                <div>
                                    <dt>{t('Reason')}</dt>
                                    <dd>{order.cancellation_reason}</dd>
                                </div>
                            )}
                        </dl>
                        {order.status === 'accepted' && (
                            <small>
                                {t(
                                    order.origin !== 'fixed_request'
                                        ? 'Verified buyer acceptance. Payment and delivery are separate.'
                                        : 'Buyer acceptance recorded. Billing and delivery are separate.',
                                )}
                            </small>
                        )}
                        {order.status === 'requested' &&
                            !action &&
                            (orderOperations.cancel ||
                                orderOperations.confirm) && (
                                <div className="sales-order-actions">
                                    {orderOperations.cancel && (
                                        <Button
                                            onClick={() => setAction('cancel')}
                                        >
                                            {t('Cancel order')}
                                        </Button>
                                    )}
                                    {orderOperations.confirm && (
                                        <Button
                                            variant="primary"
                                            loading={review.processing}
                                            onClick={() =>
                                                review.patch(
                                                    endpoint + '/confirm',
                                                )
                                            }
                                        >
                                            <Check size={15} />
                                            {t('Confirm order')}
                                        </Button>
                                    )}
                                </div>
                            )}
                        {order.status === 'confirmed' &&
                            !action &&
                            (orderOperations.cancel ||
                                orderOperations.accept) && (
                                <div className="sales-order-actions">
                                    {orderOperations.cancel && (
                                        <Button
                                            onClick={() => setAction('cancel')}
                                        >
                                            {t('Cancel order')}
                                        </Button>
                                    )}
                                    {orderOperations.accept && (
                                        <Button
                                            variant="primary"
                                            onClick={() => setAction('accept')}
                                        >
                                            <ClipboardCheck size={15} />
                                            {t('Record buyer acceptance')}
                                        </Button>
                                    )}
                                </div>
                            )}
                        {action && orderOperations[action] && (
                            <form
                                className="sales-order-fields"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    review.patch(endpoint + '/' + action);
                                }}
                            >
                                {action === 'accept' ? (
                                    <>
                                        <strong>
                                            {t('Record buyer acceptance')}
                                        </strong>
                                        <div>
                                            {t('Buyer acceptance date')}
                                            <DateField
                                                label={t(
                                                    'Buyer acceptance date',
                                                )}
                                                value={
                                                    review.data
                                                        .buyer_accepted_on
                                                }
                                                onChange={(value) =>
                                                    review.setData(
                                                        'buyer_accepted_on',
                                                        value,
                                                    )
                                                }
                                                required
                                            />
                                        </div>
                                        <div className="sales-order-fields">
                                            <span>
                                                {t('Acceptance reference')}{' '}
                                                <HelpTip
                                                    label={t(
                                                        'Acceptance reference',
                                                    )}
                                                >
                                                    {t(
                                                        'Record the reference to the buyer’s documented acceptance. Do not include private correspondence or payment details.',
                                                    )}
                                                </HelpTip>
                                            </span>
                                            <input
                                                aria-label={t(
                                                    'Acceptance reference',
                                                )}
                                                value={
                                                    review.data
                                                        .acceptance_reference
                                                }
                                                onChange={(e) =>
                                                    review.setData(
                                                        'acceptance_reference',
                                                        e.target.value,
                                                    )
                                                }
                                                maxLength={160}
                                                required
                                            />
                                        </div>
                                    </>
                                ) : (
                                    <label>
                                        {t('Cancellation reason')}
                                        <textarea
                                            rows={3}
                                            value={review.data.reason}
                                            maxLength={500}
                                            onChange={(e) =>
                                                review.setData(
                                                    'reason',
                                                    e.target.value,
                                                )
                                            }
                                            required
                                        />
                                    </label>
                                )}
                                <div className="sales-order-actions">
                                    <Button
                                        onClick={() => {
                                            setAction(null);
                                            review.clearErrors();
                                        }}
                                    >
                                        {t('Back')}
                                    </Button>
                                    <Button
                                        variant={
                                            action === 'cancel'
                                                ? 'danger'
                                                : 'primary'
                                        }
                                        type="submit"
                                        loading={review.processing}
                                    >
                                        {t(
                                            action === 'accept'
                                                ? 'Record acceptance'
                                                : 'Cancel order',
                                        )}
                                    </Button>
                                </div>
                            </form>
                        )}
                        {Object.entries(review.errors).map(([key, message]) => (
                            <small key={key} role="alert">
                                {message}
                            </small>
                        ))}
                    </section>
                )}
            </div>
        </Panel>
    );
}

export default function Orders({
    organization,
    table,
    selected,
    counts,
    today,
    orderOperations,
}: Props) {
    const { t, locale } = useT();
    const f = useFormat();
    const { url } = usePage();
    const base = `/work/${organization.slug}/sales/orders`;
    const [creating, setCreating] = useState(false);
    function open(row: Row) {
        setCreating(false);
        const target = new URL(url, window.location.origin);
        target.searchParams.set('open', String(row.id));
        router.get(
            target.toString(),
            {},
            {
                preserveScroll: true,
                preserveState: true,
                only: ['selected', 'orderOperations'],
            },
        );
    }
    return (
        <div className="sales-order-workspace">
            <Head title={t('Orders')} />
            <div className="sales-order-layout">
                <div className="sales-order-main">
                    <div className="sales-order-counts">
                        {statuses.map(([code, label]) => (
                            <Panel className="sales-order-count" key={code}>
                                <OrderStatus status={code} />
                                <strong>{f.number(counts[code] ?? 0)}</strong>
                                <small className="sr-only">{t(label)}</small>
                            </Panel>
                        ))}
                    </div>
                    <DataTable
                        id="sales-orders-register"
                        title={t('Orders')}
                        rows={table.rows}
                        serverState={table.serverState}
                        onQueryChange={(q) =>
                            tableVisit(url, q, [
                                'table',
                                'selected',
                                'orderOperations',
                            ])
                        }
                        inlineFilters
                        maxPageSize={50}
                        allowExport={orderOperations.export}
                        exportCurrentPage
                        buildActions={
                            orderOperations.create ? (
                                <Button
                                    variant="primary"
                                    size="sm"
                                    onClick={() => setCreating(true)}
                                >
                                    <Plus size={15} />
                                    {t('New order')}
                                </Button>
                            ) : undefined
                        }
                        empty={t(
                            orderOperations.create
                                ? 'No orders yet. Create a request from an approved package.'
                                : 'No orders yet.',
                        )}
                        columns={[
                            {
                                key: 'reference',
                                label: t('Order'),
                                value: (r) => r.reference,
                                phone: 'title',
                                render: (r) => (
                                    <button
                                        type="button"
                                        className="sales-order-link"
                                        onClick={() => open(r)}
                                        aria-pressed={selected?.id === r.id}
                                    >
                                        {r.reference}
                                    </button>
                                ),
                            },
                            {
                                key: 'account_name',
                                label: t('Client account'),
                                value: (r) => r.account_name,
                                phone: 'meta',
                            },
                            {
                                key: 'offer_name',
                                label: t('Package'),
                                value: (r) =>
                                    locale.startsWith('fr')
                                        ? r.offer_fr
                                        : r.offer_name,
                                sortable: false,
                                phone: 'hide',
                            },
                            {
                                key: 'origin',
                                label: t('Order source'),
                                value: (r) => r.origin,
                                render: (r) => t(originLabel(r.origin)),
                                filter: true,
                                facetLabel: (value) => t(originLabel(value)),
                                phone: 'hide',
                            },
                            {
                                key: 'status',
                                label: t('Status'),
                                value: (r) => r.status,
                                render: (r) => (
                                    <OrderStatus status={r.status} />
                                ),
                                filter: true,
                                facetLabel: (value) => t(statusLabel(value)),
                                phone: 'meta',
                            },
                            {
                                key: 'total',
                                label: t('Total'),
                                value: (r) => r.total,
                                render: (r) =>
                                    f.money(r.total, r.currency, r.minor_units),
                                sortable: false,
                                decimalExport: true,
                                align: 'right',
                                phone: 'meta',
                            },
                            {
                                key: 'currency',
                                label: t('Currency'),
                                value: (r) => r.currency,
                                filter: true,
                                hidden: true,
                            },
                            {
                                key: 'created',
                                label: t('Date'),
                                value: (r) => r.created,
                                render: (r) => f.date(r.created),
                                hidden: true,
                                phone: 'hide',
                            },
                        ]}
                    />
                </div>
                {creating && orderOperations.create ? (
                    <CreateOrder base={base} close={() => setCreating(false)} />
                ) : selected ? (
                    <OrderDetail
                        key={selected.id + ':' + selected.revision}
                        base={base}
                        order={selected}
                        today={today}
                        orderOperations={orderOperations}
                    />
                ) : (
                    <Panel
                        className="sales-order-panel"
                        title={
                            <span className="sales-order-heading">
                                <ShoppingCart size={18} />
                                {t('Order details')}
                            </span>
                        }
                    >
                        <p>{t('Select an order to review its terms.')}</p>
                    </Panel>
                )}
            </div>
        </div>
    );
}
Orders.layout = { breadcrumbs: [{ title: 'Orders', href: '#' }] };
