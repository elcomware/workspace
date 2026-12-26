import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import {
    Check,
    CheckCircle2,
    CircleX,
    Clock3,
    FilePenLine,
    Building2,
    ChevronRight,
    ChevronLeft,
    FileText,
    Pencil,
    Plus,
    Printer,
    Send,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { createPortal } from 'react-dom';
import { Button } from '@/components/design-system/Button';
import { DataTable } from '@/components/design-system/DataTable';
import { Panel } from '@/components/design-system/Panel';
import { HelpTip } from '@/components/design-system/HelpTip';
import {
    Badge,
    byLead,
    Dialog,
    DocumentContact,
    draftQuote,
    isOpen,
    money,
    offset,
    refNo,
    serviceNames,
    stamp,
    title,
    today,
    useSalesFilter,
    type Ctx,
    type Lead,
    type Quote,
    type QuoteItem,
} from './sales-model';
import { actionIcons } from '@/components/design-system/actionIcons';
import { ElcomwareLogo } from '@/components/design-system/ElcomwareLogo';
import '@Modules/Sales/resources/css/proposal-register.css';

const clientOf = (c: Ctx, q: Quote) => {
    const l = c.leads.find((x) => x.id === q.leadId);
    return l?.organisation || l?.name;
};

const proposalStatuses = ['Draft', 'Shared', 'Accepted', 'Declined'] as const;

function currencyTotals(quotes: Quote[], fallback: string) {
    const totals = new Map<string, number>();
    for (const quote of quotes) {
        const currency = quote.currency || fallback;
        totals.set(currency, (totals.get(currency) ?? 0) + quote.total);
    }
    return [...totals].sort(([a], [b]) => a.localeCompare(b));
}

export function Proposals({ c }: { c: Ctx }) {
    const formatter = useFormat();
    const { t, tc } = useT();
    const [choose, setChoose] = useState(false);
    const [status, setStatus] = useSalesFilter(c, 'status');
    const live = c.quotes.filter((q) => q.status !== 'Superseded');
    const quotes = live
        .filter((q) => !status || q.status === status)
        .sort((a, b) => b.created.localeCompare(a.created));
    const shared = live.filter((q) => q.status === 'Shared');
    const currency = c.organization.currency;
    const totalsOf = (records: Quote[]) =>
        currencyTotals(records, currency).map(([code, total]) => (
            <strong key={code}>{money(formatter, total, code)}</strong>
        ));
    return (
        <>
            <div className="sales-proposal-overview">
                <div
                    className="sales-proposal-statuses"
                    role="group"
                    aria-label={t('Filter by proposal status')}
                >
                    {proposalStatuses.map((value) => {
                        const byStatus = live.filter((q) => q.status === value);
                        const Icon = {
                            Draft: FilePenLine,
                            Shared: Clock3,
                            Accepted: CheckCircle2,
                            Declined: CircleX,
                        }[value];
                        return (
                            <Button
                                key={value}
                                className="sales-proposal-status"
                                data-status={value}
                                aria-pressed={status === value}
                                onClick={() =>
                                    setStatus(status === value ? '' : value)
                                }
                            >
                                <span className="sales-proposal-status-heading">
                                    <span className="v-icon-tile is-sm">
                                        <Icon size={16} aria-hidden />
                                    </span>
                                    <span>{t(value)}</span>
                                    <strong>
                                        {formatter.number(byStatus.length)}
                                    </strong>
                                </span>
                                <span className="sales-proposal-amounts">
                                    {byStatus.length ? totalsOf(byStatus) : '—'}
                                </span>
                            </Button>
                        );
                    })}
                </div>
                <Panel
                    className="sales-proposal-awaiting"
                    title={
                        <>
                            <span className="v-icon-tile is-sm">
                                <Clock3 size={16} aria-hidden />
                            </span>
                            {t('Awaiting review')}{' '}
                            <HelpTip label={t('Awaiting review')}>
                                {t(
                                    'Shared proposals are awaiting a response. Amounts are grouped by currency.',
                                )}
                            </HelpTip>
                        </>
                    }
                    actions={
                        c.salesAccess.proposalsCreate && (
                            <Button
                                size="sm"
                                variant="primary"
                                onClick={() => setChoose(true)}
                            >
                                <Plus size={16} aria-hidden />
                                {t('New proposal')}
                            </Button>
                        )
                    }
                >
                    <div className="sales-proposal-amounts">
                        <strong>
                            {tc(
                                ':shown shared proposal|:shown shared proposals',
                                shared.length,
                                { shown: formatter.number(shared.length) },
                            )}
                        </strong>
                        {totalsOf(shared)}
                    </div>
                </Panel>
            </div>
            <DataTable
                title={t('Proposal register')}
                allowExport={c.salesAccess.proposalsExport}
                rows={quotes}
                empty={t('No matching proposals.')}
                columns={[
                    {
                        key: 'title',
                        phone: 'title',
                        label: t('Proposal'),
                        value: (q) => q.title,
                        render: (q) => (
                            <div>
                                <Button
                                    variant="ghost"
                                    className="sales-proposal-record-link"
                                    onClick={() => c.go('proposals', q.id)}
                                >
                                    <span className="v-icon-tile is-sm">
                                        <FileText size={16} aria-hidden />
                                    </span>
                                    {q.title}
                                </Button>
                            </div>
                        ),
                    },
                    { key: 'ref', label: t('Reference'), value: refNo },
                    {
                        key: 'client',
                        label: t('Client'),
                        value: (q) => clientOf(c, q) || t('Unlinked'),
                        filter: true,
                    },
                    {
                        key: 'status',
                        phone: 'meta',
                        label: t('Status'),
                        filter: true,
                        value: (q) => t(q.status),
                        render: (q) => (
                            <Badge value={q.status} label={t(q.status)} />
                        ),
                    },
                    {
                        key: 'expires',
                        phone: 'meta',
                        label: t('Valid until'),
                        value: (q) => q.validUntil,
                        render: (q) =>
                            q.validUntil ? stamp(formatter, q.validUntil) : '—',
                    },
                    {
                        key: 'amount',
                        phone: 'meta',
                        label: t('Value'),
                        // This value feeds both CSV and search; do not rank unlike currencies.
                        value: (q) => `${q.currency || currency} ${q.total}`,
                        sortable: false,
                        render: (q) =>
                            money(formatter, q.total, q.currency || currency),
                        align: 'right',
                    },
                ]}
                actions={(q) => {
                    const l = c.leads.find((x) => x.id === q.leadId);
                    return [
                        {
                            icon: actionIcons.proposal,
                            label: t('Open proposal'),
                            run: () => c.go('proposals', q.id),
                        },
                        ...(l && c.salesAccess.pipeline
                            ? [
                                  {
                                      icon: actionIcons.open,
                                      label: t('View enquiry'),
                                      run: () => c.go('crm', l.id),
                                  },
                              ]
                            : []),
                        ...(l && c.salesAccess.proposalsDraft
                            ? [
                                  {
                                      icon: actionIcons.duplicate,
                                      label: t('Create branded copy'),
                                      run: () => draftQuote(formatter, c, l, q),
                                  },
                              ]
                            : []),
                        ...(q.projectId
                            ? [
                                  {
                                      icon: actionIcons.project,
                                      label: t('Open project'),
                                      run: () =>
                                          c.go(
                                              'projects',
                                              q.projectId ?? undefined,
                                          ),
                                  },
                              ]
                            : []),
                    ];
                }}
            />
            {choose && (
                <Dialog
                    label={t('Choose an open enquiry')}
                    closeLabel={t('Close')}
                    close={() => setChoose(false)}
                >
                    <p className="sales-help">
                        {t(
                            'Choose an enquiry to open or prepare its proposal.',
                        )}
                    </p>
                    <div className="sales-choices sales-proposal-choices">
                        {c.leads.filter(isOpen).map((l) => {
                            const draft = byLead(c, l).find(
                                (q) =>
                                    q.status === 'Shared' ||
                                    q.status === 'Draft',
                            );
                            return (
                                <button
                                    key={l.id}
                                    onClick={() =>
                                        c.go('proposals', draft?.id || l.id)
                                    }
                                >
                                    <span className="v-icon-tile is-sm">
                                        <Building2 size={18} aria-hidden />
                                    </span>
                                    <span className="sales-proposal-choice-copy">
                                        <strong>{title(l)}</strong>
                                        <small>
                                            {serviceNames[l.service] && (
                                                <>
                                                    {t(serviceNames[l.service])}{' '}
                                                    ·{' '}
                                                </>
                                            )}
                                            {l.name}
                                        </small>
                                    </span>
                                    <Badge
                                        value={draft?.status || 'New'}
                                        label={t(draft?.status || 'New')}
                                    />
                                    <ChevronRight size={16} aria-hidden />
                                </button>
                            );
                        })}
                        <button
                            className="sales-link"
                            onClick={() => c.go('crm')}
                        >
                            {t('Open sales pipeline')}
                        </button>
                    </div>
                </Dialog>
            )}
        </>
    );
}

type Form = {
    title: string;
    validUntil: string;
    notes: string;
    items: QuoteItem[];
};

function seed(c: Ctx, l: Lead): Form {
    const currency = l.currency || c.organization.currency;
    const offer = c.offers.find(
        (item) => !item.price_currency || item.price_currency === currency,
    );
    return {
        title: (l.title || serviceNames[l.service]) + ' for ' + title(l),
        validUntil: offset(30),
        notes: '',
        items: l.requestedOffers.length
            ? l.requestedOffers.map((o) => ({
                  offerId: o.id.startsWith('offer-')
                      ? Number(o.id.slice(6))
                      : null,
                  label: o.label,
                  qty: 1,
                  price: o.price,
                  taxRate: 0,
              }))
            : [
                  {
                      offerId: offer?.id ?? null,
                      label: offer?.name || serviceNames[l.service],
                      qty: 1,
                      price: offer ? Number(offer.price_amount) : 0,
                      taxRate: 0,
                  },
              ],
    };
}

const totalOf = (items: QuoteItem[]) =>
    items.reduce((v, i) => v + i.qty * i.price * (1 + i.taxRate / 100), 0);

export function Proposal({ c, l, quote }: { c: Ctx; l: Lead; quote?: Quote }) {
    const formatter = useFormat();
    const { t } = useT();
    const [form, setForm] = useState<Form>(() =>
        quote
            ? {
                  title: quote.title,
                  validUntil: quote.validUntil,
                  notes: quote.notes,
                  items: quote.items,
              }
            : seed(c, l),
    );
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [decline, setDecline] = useState(false);
    const [reason, setReason] = useState('');
    const [preview, setPreview] = useState(false);
    const [editing, setEditing] = useState(
        !quote
            ? c.salesAccess.proposalsCreate
            : quote.status === 'Draft' && c.salesAccess.proposalsUpdate,
    );
    const signed = !!l.contractReference;
    const [choice, setChoice] = useState('');
    const stages = [
        ['Discover', 'identity'],
        ['Develop', 'technology'],
        ['Deploy', 'environment'],
    ].filter(([stage]) => quote?.entryStages.includes(stage));
    const start =
        stages.length === 1
            ? stages[0][0]
            : stages.some(([stage]) => stage === choice)
              ? choice
              : '';
    const currency = quote?.currency || l.currency || c.organization.currency;
    const availableOffers = c.offers.filter(
        (offer) => !offer.price_currency || offer.price_currency === currency,
    );
    const shown = editing || !quote ? form : quote;
    const status = editing || !quote ? 'Draft' : quote.status;
    const total = editing || !quote ? totalOf(form.items) : quote.total;
    const expired = !!shown.validUntil && shown.validUntil < today();
    function line(index: number, values: Partial<QuoteItem>) {
        setForm({
            ...form,
            items: form.items.map((item, i) =>
                i === index ? { ...item, ...values } : item,
            ),
        });
    }
    function done(ok: boolean, err: string) {
        setBusy(false);
        if (ok) {
            setDecline(false);
            setError('');
        } else setError(err);
    }
    function save(share: boolean) {
        if (
            busy ||
            !isOpen(l) ||
            signed ||
            (quote
                ? !c.salesAccess.proposalsUpdate
                : !c.salesAccess.proposalsCreate) ||
            (share && !c.salesAccess.proposalsShare)
        )
            return;
        if (
            !form.title.trim() ||
            !form.items.length ||
            form.items.some(
                (i) =>
                    !i.label.trim() ||
                    !Number.isFinite(i.qty) ||
                    i.qty <= 0 ||
                    i.qty > 1000 ||
                    !Number.isFinite(i.price) ||
                    i.price < 0 ||
                    i.price > 1e11,
            ) ||
            totalOf(form.items) <= 0 ||
            !form.validUntil
        )
            return setError(
                'Enter a title, a validity date and at least one priced item.',
            );
        if (form.validUntil < today())
            return setError(
                'The quote has expired. Update its validity date and share it again.',
            );
        setBusy(true);
        c.post(
            '/leads/' + l.id + '/proposals',
            {
                title: form.title,
                expires_on: form.validUntil,
                terms: form.notes,
                share,
                reference: quote?.reference ?? '',
                lines: form.items.map((i) => ({
                    offer_id: i.offerId,
                    description: i.label,
                    quantity: i.qty,
                    unit_price: i.price,
                    tax_rate: i.taxRate,
                })),
            },
            (ok, err) => {
                done(ok, err);
                if (ok) {
                    setEditing(false);
                    setPreview(share);
                }
            },
        );
    }
    function decide(accept: boolean) {
        if (
            !quote ||
            busy ||
            (accept
                ? !c.salesAccess.proposalsAccept
                : !c.salesAccess.proposalsDecline)
        )
            return;
        setBusy(true);
        if (accept)
            c.post(
                '/proposals/' + quote.recordId + '/accept',
                { starts: today(), entry_stage: start },
                done,
            );
        else
            c.post(
                '/proposals/' + quote.recordId + '/decline',
                { reason },
                done,
            );
    }
    const review =
        preview && quote?.status === 'Shared' && isOpen(l) && !signed;
    const readOnly = !editing || !isOpen(l) || signed;
    const paper = (
        <section className="sales-paper sales-proposal-paper">
            <div className="sales-between sales-proposal-letterhead">
                <ElcomwareLogo adaptive />
                <Badge value={status} label={t(status)} />
            </div>
            <div className="sales-proposal-paper-title">
                <p className="sales-ref">
                    {t('Proposal')} · {quote ? refNo(quote) : t('Draft')}
                </p>
                <h2>{shown.title}</h2>
            </div>
            <div className="sales-proposal-paper-meta">
                <div>
                    <small>{t('Prepared for')}</small>
                    <strong>{title(l)}</strong>
                    {l.organisation && <span>{l.name}</span>}
                </div>
                <div>
                    <small>
                        {t('Issued')}{' '}
                        {stamp(formatter, quote?.created || today())}
                    </small>
                    <strong>
                        {t('Valid until')} {stamp(formatter, shown.validUntil)}
                    </strong>
                </div>
            </div>
            <div className="sales-proposal-paper-lines">
                <div className="sales-proposal-paper-line-head">
                    <strong>{t('Deliverable')}</strong>
                    <strong>{t('Value')}</strong>
                </div>
                {shown.items.map((i, index) => (
                    <div className="sales-line" key={index}>
                        <span>
                            <strong>{i.label}</strong>
                            <small>
                                {formatter.number(i.qty)} ×{' '}
                                {money(formatter, i.price, currency)}
                                {i.taxRate
                                    ? ' · ' +
                                      t('Tax') +
                                      ' ' +
                                      formatter.number(i.taxRate) +
                                      '%'
                                    : ''}
                            </small>
                        </span>
                        <b>{money(formatter, i.qty * i.price, currency)}</b>
                    </div>
                ))}
            </div>
            {!editing && quote && quote.tax > 0 && (
                <div className="sales-proposal-tax">
                    <span>
                        {t('Subtotal')}{' '}
                        <strong>
                            {money(formatter, quote.subtotal, currency)}
                        </strong>
                    </span>
                    <span>
                        {t('Tax')}{' '}
                        <strong>{money(formatter, quote.tax, currency)}</strong>
                    </span>
                </div>
            )}
            <div className="sales-amount">
                {t('Estimated total')}{' '}
                <strong>{money(formatter, total, currency)}</strong>
            </div>
            {shown.notes && (
                <div className="sales-proposal-terms">
                    <strong>{t('Delivery notes and terms')}</strong>
                    <p className="sales-prose">{shown.notes}</p>
                </div>
            )}
            <footer className="sales-proposal-paper-foot">
                <DocumentContact c={c} />
                <small>
                    {t(
                        status === 'Accepted'
                            ? 'Accepted proposal. The agreed scope is recorded in the contract.'
                            : status === 'Declined'
                              ? 'Proposal declined. This version is retained in the record.'
                              : status === 'Superseded'
                                ? 'A later revision replaced this version.'
                                : status === 'Draft'
                                  ? 'Draft proposal. Review before sharing.'
                                  : 'Estimate for review. Acceptance signs a contract for the agreed scope.',
                    )}
                </small>
            </footer>
        </section>
    );
    const proposalSummary = (
        <Panel
            className="sales-proposal-summary-panel"
            title={
                <>
                    <span className="v-icon-tile is-sm">
                        <FileText size={17} aria-hidden />
                    </span>
                    {t('Proposal summary')}
                </>
            }
        >
            <div className="sales-proposal-summary-total">
                <span>{t('Estimated total')}</span>
                <strong>{money(formatter, total, currency)}</strong>
            </div>
            <dl className="sales-proposal-meta">
                <div>
                    <dt>{t('Prepared for')}</dt>
                    <dd>
                        {title(l)}
                        {l.organisation && <small>{l.name}</small>}
                    </dd>
                </div>
                <div>
                    <dt>{t('Status')}</dt>
                    <dd>
                        <Badge value={status} label={t(status)} />
                    </dd>
                </div>
                {quote && (
                    <div>
                        <dt>{t('Reference')}</dt>
                        <dd>{refNo(quote)}</dd>
                    </div>
                )}
                <div>
                    <dt>{t('Valid until')}</dt>
                    <dd>
                        {shown.validUntil
                            ? stamp(formatter, shown.validUntil)
                            : '—'}
                    </dd>
                </div>
                {l.contractReference && (
                    <div>
                        <dt>{t('Contract')}</dt>
                        <dd>
                            {l.contractReference}
                            {l.contractStarts && (
                                <small>
                                    {stamp(formatter, l.contractStarts)}
                                </small>
                            )}
                        </dd>
                    </div>
                )}
            </dl>
            {c.salesAccess.pipeline && (
                <Button
                    variant="ghost"
                    size="sm"
                    onClick={() => c.go('crm', l.id)}
                >
                    {t('View enquiry')}
                    <ChevronRight size={14} aria-hidden />
                </Button>
            )}
        </Panel>
    );
    return (
        <>
            <div className="sales-head sales-proposal-detail-head">
                <div className="sales-record-title">
                    <button
                        className="sales-link"
                        onClick={() => c.go('proposals')}
                    >
                        <ChevronLeft />
                        {t('Proposals')}
                    </button>
                    <div>
                        <h2>
                            {t(
                                readOnly
                                    ? review
                                        ? 'Client preview'
                                        : 'Proposal details'
                                    : quote
                                      ? 'Edit proposal'
                                      : 'New proposal',
                            )}
                        </h2>
                        <small>{title(l)}</small>
                    </div>
                </div>
                <div className="sales-actions">
                    {c.salesAccess.proposalsDraft &&
                        readOnly &&
                        !review &&
                        quote && (
                            <Button
                                onClick={() =>
                                    draftQuote(formatter, c, l, quote)
                                }
                            >
                                <FileText />
                                {t('Create branded copy')}
                            </Button>
                        )}
                    {readOnly && c.salesAccess.proposalsExport && (
                        <Button onClick={() => window.print()}>
                            <Printer />
                            {t('Print / PDF')}
                        </Button>
                    )}
                    {readOnly &&
                        c.salesAccess.proposalsUpdate &&
                        isOpen(l) &&
                        !signed &&
                        !review &&
                        quote &&
                        quote.status !== 'Accepted' &&
                        quote.status !== 'Superseded' && (
                            <Button
                                onClick={() => {
                                    setForm({
                                        title: quote.title,
                                        notes: quote.notes,
                                        items: quote.items,
                                        validUntil:
                                            quote.status === 'Declined' ||
                                            quote.validUntil < today()
                                                ? offset(30)
                                                : quote.validUntil,
                                    });
                                    setEditing(true);
                                    setError('');
                                }}
                            >
                                <Pencil />
                                {t(
                                    quote.status === 'Declined'
                                        ? 'Revise proposal'
                                        : 'Edit proposal',
                                )}
                            </Button>
                        )}
                    {readOnly &&
                        isOpen(l) &&
                        !signed &&
                        quote?.status === 'Shared' && (
                            <Button onClick={() => setPreview(!review)}>
                                {t(review ? 'Team view' : 'Client preview')}
                            </Button>
                        )}
                    {l.projectId && (
                        <Button
                            variant="primary"
                            onClick={() =>
                                c.go('projects', l.projectId ?? undefined)
                            }
                        >
                            {t('Open project')}
                        </Button>
                    )}
                </div>
            </div>
            {!readOnly ? (
                <div className="sales-proposal-detail-grid">
                    <form
                        className="sales-builder sales-proposal-editor"
                        onSubmit={(e) => {
                            e.preventDefault();
                            save(
                                (
                                    e.nativeEvent as SubmitEvent
                                ).submitter?.getAttribute('value') === 'share',
                            );
                        }}
                    >
                        <Panel
                            title={
                                <>
                                    <span className="v-icon-tile is-sm">
                                        <FilePenLine size={16} aria-hidden />
                                    </span>
                                    {t('Proposal details')}
                                </>
                            }
                        >
                            <div className="sales-quotehead">
                                <label>
                                    {t('Proposal title')}

                                    <input
                                        required
                                        maxLength={250}
                                        value={form.title}
                                        onChange={(e) =>
                                            setForm({
                                                ...form,
                                                title: e.target.value,
                                            })
                                        }
                                    />
                                </label>
                                <label>
                                    {t('Valid until')}

                                    <input
                                        required
                                        type="date"
                                        value={form.validUntil}
                                        min={today()}
                                        onChange={(e) =>
                                            setForm({
                                                ...form,
                                                validUntil: e.target.value,
                                            })
                                        }
                                    />
                                </label>
                            </div>
                        </Panel>
                        <Panel
                            className="sales-proposal-scope"
                            title={
                                <>
                                    <span className="v-icon-tile is-sm">
                                        <FileText size={16} aria-hidden />
                                    </span>
                                    {t('Scope and pricing')}
                                </>
                            }
                            actions={
                                availableOffers.length > 0 && (
                                    <select
                                        aria-label={t('Add a published offer')}
                                        value=""
                                        onChange={(e) => {
                                            const offer = availableOffers.find(
                                                (o) =>
                                                    String(o.id) ===
                                                    e.target.value,
                                            );
                                            if (offer)
                                                setForm({
                                                    ...form,
                                                    items: [
                                                        ...form.items,
                                                        {
                                                            offerId: offer.id,
                                                            qty: 1,
                                                            label: offer.name,
                                                            price: Number(
                                                                offer.price_amount,
                                                            ),
                                                            taxRate: 0,
                                                        },
                                                    ],
                                                });
                                        }}
                                    >
                                        <option value="">
                                            {t('Add a published offer')}
                                        </option>
                                        {availableOffers.map((o) => (
                                            <option value={o.id} key={o.id}>
                                                {o.name}
                                            </option>
                                        ))}
                                    </select>
                                )
                            }
                        >
                            {form.items.map((item, index) => (
                                <div className="sales-item" key={index}>
                                    <label>
                                        {t('Deliverable')}

                                        <input
                                            required
                                            maxLength={250}
                                            value={item.label}
                                            onChange={(e) =>
                                                line(index, {
                                                    label: e.target.value,
                                                })
                                            }
                                        />
                                    </label>
                                    <label>
                                        {t('Quantity')}

                                        <input
                                            type="number"
                                            required
                                            min={1}
                                            max={1000}
                                            value={item.qty || ''}
                                            onChange={(e) =>
                                                line(index, {
                                                    qty: Number(e.target.value),
                                                })
                                            }
                                        />
                                    </label>
                                    <label>
                                        {t('Unit price')} (
                                        {currency === 'XOF' ? 'FCFA' : currency}
                                        )
                                        <input
                                            type="number"
                                            min={0}
                                            step="0.0001"
                                            max={1e11}
                                            required
                                            value={item.price}
                                            onChange={(e) =>
                                                line(index, {
                                                    price: Number(
                                                        e.target.value,
                                                    ),
                                                })
                                            }
                                        />
                                    </label>
                                    <button
                                        type="button"
                                        className="sales-icon"
                                        disabled={form.items.length === 1}
                                        aria-label={t('Remove item :number', {
                                            number: index + 1,
                                        })}
                                        onClick={() =>
                                            setForm({
                                                ...form,
                                                items: form.items.filter(
                                                    (_, i) => i !== index,
                                                ),
                                            })
                                        }
                                    >
                                        <Trash2 />
                                    </button>
                                </div>
                            ))}
                            <button
                                className="sales-link"
                                type="button"
                                onClick={() =>
                                    setForm({
                                        ...form,
                                        items: [
                                            ...form.items,
                                            {
                                                offerId: null,
                                                qty: 1,
                                                label: '',
                                                price: 0,
                                                taxRate: 0,
                                            },
                                        ],
                                    })
                                }
                            >
                                <Plus />
                                {t('Add line item')}
                            </button>
                        </Panel>
                        <Panel title={t('Delivery notes and terms')}>
                            <label className="sales-proposal-terms-input">
                                <span className="sr-only">
                                    {t('Delivery notes and terms')}
                                </span>
                                <textarea
                                    rows={3}
                                    maxLength={2500}
                                    placeholder={t(
                                        'Include milestones, taxes, payment dates or exclusions.',
                                    )}
                                    value={form.notes}
                                    onChange={(e) =>
                                        setForm({
                                            ...form,
                                            notes: e.target.value,
                                        })
                                    }
                                />
                            </label>
                        </Panel>
                        <div className="sales-proposal-editor-actions">
                            <small>
                                {t(
                                    'Saving creates a new revision of this proposal. Sharing marks it as sent and schedules a follow-up.',
                                )}
                            </small>
                            <div className="sales-end">
                                <Button
                                    type="submit"
                                    value="draft"
                                    disabled={busy}
                                >
                                    {t('Save draft')}
                                </Button>
                                {c.salesAccess.proposalsShare && (
                                    <Button
                                        variant="primary"
                                        type="submit"
                                        value="share"
                                        disabled={busy}
                                    >
                                        <Send />
                                        {t('Share for review')}
                                    </Button>
                                )}
                            </div>
                        </div>
                    </form>
                    <aside className="sales-proposal-side">
                        {proposalSummary}
                    </aside>
                </div>
            ) : (
                <div className="sales-proposal-detail-grid sales-proposal-reading">
                    <div className="sales-document sales-proposal-document">
                        {paper}
                    </div>
                    {createPortal(
                        <div className="sales-print sales-root">{paper}</div>,
                        document.body,
                    )}
                    <aside className="sales-proposal-side">
                        {proposalSummary}
                        {quote?.status === 'Draft' &&
                            c.salesAccess.proposalsShare &&
                            isOpen(l) &&
                            !signed && (
                                <div className="sales-end">
                                    <Button
                                        variant="primary"
                                        disabled={busy}
                                        onClick={() => {
                                            setBusy(true);
                                            c.post(
                                                '/proposals/' +
                                                    quote.recordId +
                                                    '/share',
                                                {},
                                                done,
                                            );
                                        }}
                                    >
                                        {t('Share for review')}
                                    </Button>
                                </div>
                            )}
                        {quote?.status === 'Shared' &&
                            isOpen(l) &&
                            !signed &&
                            !review &&
                            (c.salesAccess.proposalsAccept ||
                                c.salesAccess.proposalsDecline) && (
                                <p className="sales-notice">
                                    {t(
                                        'Shared for review. Use Client preview to record the client’s decision.',
                                    )}
                                </p>
                            )}
                        {quote?.status === 'Superseded' && (
                            <p className="sales-notice">
                                {t('A later revision replaced this version.')}
                            </p>
                        )}
                        {review &&
                            (c.salesAccess.proposalsAccept ||
                                c.salesAccess.proposalsDecline) && (
                                <Panel
                                    className="sales-decision sales-proposal-decision"
                                    title={
                                        <>
                                            <span className="v-icon-tile is-sm">
                                                <CheckCircle2
                                                    size={16}
                                                    aria-hidden
                                                />
                                            </span>
                                            {t('Record buyer decision')}
                                        </>
                                    }
                                >
                                    <p className="sales-help">
                                        {t(
                                            expired
                                                ? 'This proposal has expired. Return to the team view to revise it.'
                                                : c.salesAccess.proposalsAccept
                                                  ? 'Record the confirmed buyer decision. Acceptance opens the agreed project and signs the contract.'
                                                  : 'Record the buyer’s confirmed decline and feedback.',
                                        )}
                                    </p>
                                    {c.salesAccess.proposalsAccept &&
                                        !decline &&
                                        !expired &&
                                        stages.length > 1 && (
                                            <label>
                                                {t(
                                                    'Which work should we start with?',
                                                )}

                                                <select
                                                    value={choice}
                                                    onChange={(e) =>
                                                        setChoice(
                                                            e.target.value,
                                                        )
                                                    }
                                                >
                                                    <option value="">
                                                        {t(
                                                            'Choose the first priority',
                                                        )}
                                                    </option>
                                                    {stages.map(
                                                        ([stage, service]) => (
                                                            <option
                                                                key={stage}
                                                                value={stage}
                                                            >
                                                                {t(
                                                                    serviceNames[
                                                                        service
                                                                    ],
                                                                )}
                                                            </option>
                                                        ),
                                                    )}
                                                </select>
                                            </label>
                                        )}
                                    {decline ? (
                                        <>
                                            <label>
                                                {t('Feedback')}

                                                <textarea
                                                    rows={3}
                                                    maxLength={1000}
                                                    value={reason}
                                                    onChange={(e) =>
                                                        setReason(
                                                            e.target.value,
                                                        )
                                                    }
                                                    placeholder={t(
                                                        'What should change?',
                                                    )}
                                                />
                                            </label>
                                            <div className="sales-end">
                                                <Button
                                                    onClick={() =>
                                                        setDecline(false)
                                                    }
                                                >
                                                    {t('Cancel')}
                                                </Button>
                                                <Button
                                                    variant="primary"
                                                    disabled={busy}
                                                    onClick={() =>
                                                        decide(false)
                                                    }
                                                >
                                                    {t('Decline proposal')}
                                                </Button>
                                            </div>
                                        </>
                                    ) : (
                                        <div className="sales-end">
                                            {c.salesAccess.proposalsDecline && (
                                                <Button
                                                    onClick={() =>
                                                        setDecline(true)
                                                    }
                                                >
                                                    {t('Decline')}
                                                </Button>
                                            )}
                                            {c.salesAccess.proposalsAccept && (
                                                <Button
                                                    variant="primary"
                                                    disabled={
                                                        busy ||
                                                        expired ||
                                                        !start
                                                    }
                                                    onClick={() => decide(true)}
                                                >
                                                    <Check />
                                                    {t('Accept proposal')}
                                                </Button>
                                            )}
                                        </div>
                                    )}
                                </Panel>
                            )}
                        {l.stage === 'Lost' && (
                            <p className="sales-notice">
                                This enquiry is closed. Reopen it in the
                                pipeline before resuming the proposal.
                            </p>
                        )}
                    </aside>
                </div>
            )}
            {error && (
                <p role="alert" className="sales-warn">
                    {t(error)}
                </p>
            )}
        </>
    );
}
