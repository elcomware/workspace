import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import {
    Check,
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
import { brandLogo } from '@/lib/media-slots';
import '../../css/proposal-register.css';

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
            <div className="sales-proposal-head">
                <div className="sales-proposal-title">
                    <h1>{t('Proposals')}</h1>
                    <div className="sales-proposal-summary">
                        <span className="v-icon-tile is-sm">
                            <FileText size={17} aria-hidden="true" />
                        </span>
                        <div>
                            <span>{t('Awaiting review')}</span>
                            <div className="sales-proposal-amounts">
                                <strong>
                                    {tc(
                                        ':shown shared proposal|:shown shared proposals',
                                        shared.length,
                                        {
                                            shown: formatter.number(
                                                shared.length,
                                            ),
                                        },
                                    )}
                                </strong>
                                {totalsOf(shared)}
                            </div>
                        </div>
                        <HelpTip label={t('Awaiting review')}>
                            {t(
                                'Shared proposals are awaiting a response. Amounts are grouped by currency.',
                            )}
                        </HelpTip>
                    </div>
                </div>
                {c.canManage && (
                    <Button variant="primary" onClick={() => setChoose(true)}>
                        <Plus size={16} aria-hidden="true" />
                        {t('New proposal')}
                    </Button>
                )}
            </div>
            <div
                className="sales-proposal-statuses"
                role="group"
                aria-label={t('Filter by proposal status')}
            >
                {proposalStatuses.map((value) => {
                    const byStatus = live.filter((q) => q.status === value);
                    return (
                        <Button
                            key={value}
                            size="sm"
                            className="sales-proposal-status"
                            aria-pressed={status === value}
                            onClick={() =>
                                setStatus(status === value ? '' : value)
                            }
                        >
                            <span className="sales-proposal-status-heading">
                                <span>{t(value)}</span>
                                <strong>
                                    {formatter.number(byStatus.length)}
                                </strong>
                            </span>
                            {byStatus.length > 0 && (
                                <span className="sales-proposal-amounts">
                                    {totalsOf(byStatus)}
                                </span>
                            )}
                        </Button>
                    );
                })}
            </div>
            <DataTable
                title={t('Proposal register')}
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
                                <button
                                    className="sales-link"
                                    onClick={() => c.go('proposals', q.id)}
                                >
                                    {q.title}
                                </button>
                                <small>{refNo(q)}</small>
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
                        ...(l
                            ? [
                                  {
                                      icon: actionIcons.open,
                                      label: t('View enquiry'),
                                      run: () => c.go('crm', l.id),
                                  },
                                  ...(c.canManage
                                      ? [
                                            {
                                                icon: actionIcons.duplicate,
                                                label: t('Create branded copy'),
                                                run: () =>
                                                    draftQuote(
                                                        formatter,
                                                        c,
                                                        l,
                                                        q,
                                                    ),
                                            },
                                        ]
                                      : []),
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
                    <div className="sales-choices">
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
                                    <span>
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
    const offer = c.offers[0];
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
        (!quote || quote.status === 'Draft') && c.canManage,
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
        if (busy || !isOpen(l) || signed) return;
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
        if (!quote || busy) return;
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
        c.canManage &&
        preview &&
        quote?.status === 'Shared' &&
        isOpen(l) &&
        !signed;
    const readOnly = !editing || !isOpen(l) || signed;
    const paper = (
        <section className="sales-paper">
            <div className="sales-between">
                <img src={brandLogo()} alt="Elcomware" />
                <Badge value={status} />
            </div>
            <p className="sales-ref">
                Proposal · {quote ? refNo(quote) : 'Draft'}
            </p>
            <h2>{shown.title}</h2>
            <div className="sales-between">
                <p>
                    <small>Prepared for</small>
                    <strong>{title(l)}</strong>
                    {l.organisation && <small>{l.name}</small>}
                </p>
                <p>
                    <small>
                        Issued {stamp(formatter, quote?.created || today())}
                    </small>
                    Valid until {stamp(formatter, shown.validUntil)}
                </p>
            </div>
            {shown.items.map((i, index) => (
                <div className="sales-line" key={index}>
                    <span>
                        <strong>{i.label}</strong>
                        <small>
                            {i.qty} × {money(formatter, i.price, currency)}
                            {i.taxRate ? ' · tax ' + i.taxRate + '%' : ''}
                        </small>
                    </span>
                    <b>{money(formatter, i.qty * i.price, currency)}</b>
                </div>
            ))}
            <div className="sales-amount">
                Estimated total{' '}
                <strong>{money(formatter, total, currency)}</strong>
            </div>
            {shown.notes && <p className="sales-prose">{shown.notes}</p>}
            <DocumentContact c={c} />
            <small>
                Estimate for review. Acceptance signs a contract for the agreed
                scope.
            </small>
        </section>
    );
    return (
        <>
            <div className="sales-head">
                <div className="sales-record-title">
                    <button
                        className="sales-link"
                        onClick={() => c.go('proposals')}
                    >
                        <ChevronLeft />
                        Proposals
                    </button>
                    <div>
                        <h2>
                            {readOnly
                                ? review
                                    ? 'Client preview'
                                    : 'Proposal details'
                                : quote
                                  ? 'Edit proposal'
                                  : 'New proposal'}
                        </h2>
                        <button
                            className="sales-link"
                            onClick={() => c.go('crm', l.id)}
                        >
                            {title(l)} · View enquiry
                        </button>
                    </div>
                </div>
                <div className="sales-actions">
                    {c.canManage && readOnly && !review && quote && (
                        <button
                            className="sales-btn"
                            onClick={() => draftQuote(formatter, c, l, quote)}
                        >
                            <FileText />
                            Create branded copy
                        </button>
                    )}
                    {readOnly && (
                        <button
                            className="sales-btn"
                            onClick={() => window.print()}
                        >
                            <Printer />
                            Print / PDF
                        </button>
                    )}
                    {readOnly &&
                        c.canManage &&
                        isOpen(l) &&
                        !signed &&
                        !review &&
                        quote &&
                        quote.status !== 'Accepted' &&
                        quote.status !== 'Superseded' && (
                            <button
                                className="sales-btn"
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
                                {quote.status === 'Declined'
                                    ? 'Revise proposal'
                                    : 'Edit proposal'}
                            </button>
                        )}
                    {readOnly &&
                        c.canManage &&
                        isOpen(l) &&
                        !signed &&
                        quote?.status === 'Shared' && (
                            <button
                                className="sales-btn"
                                onClick={() => setPreview(!review)}
                            >
                                {review ? 'Team view' : 'Client preview'}
                            </button>
                        )}
                    {l.projectId && (
                        <button
                            className="sales-btn sales-primary"
                            onClick={() =>
                                c.go('projects', l.projectId ?? undefined)
                            }
                        >
                            Open project
                        </button>
                    )}
                </div>
            </div>
            {!readOnly ? (
                <form
                    className="sales-panel sales-builder"
                    onSubmit={(e) => {
                        e.preventDefault();
                        save(
                            (
                                e.nativeEvent as SubmitEvent
                            ).submitter?.getAttribute('value') === 'share',
                        );
                    }}
                >
                    <div className="sales-quotehead">
                        <label>
                            Proposal title
                            <input
                                required
                                maxLength={250}
                                value={form.title}
                                onChange={(e) =>
                                    setForm({ ...form, title: e.target.value })
                                }
                            />
                        </label>
                        <label>
                            Valid until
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
                    <div className="sales-between">
                        <h3>Scope and pricing</h3>
                        {c.offers.length > 0 && (
                            <select
                                aria-label="Add a published offer"
                                value=""
                                onChange={(e) => {
                                    const offer = c.offers.find(
                                        (o) => String(o.id) === e.target.value,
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
                                <option value="">Add a published offer</option>
                                {c.offers.map((o) => (
                                    <option value={o.id} key={o.id}>
                                        {o.name}
                                    </option>
                                ))}
                            </select>
                        )}
                    </div>
                    {form.items.map((item, index) => (
                        <div className="sales-item" key={index}>
                            <label>
                                Deliverable
                                <input
                                    required
                                    maxLength={250}
                                    value={item.label}
                                    onChange={(e) =>
                                        line(index, { label: e.target.value })
                                    }
                                />
                            </label>
                            <label>
                                Quantity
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
                                Unit price (
                                {currency === 'XOF' ? 'FCFA' : currency})
                                <input
                                    type="number"
                                    min={0}
                                    max={1e11}
                                    required
                                    value={item.price}
                                    onChange={(e) =>
                                        line(index, {
                                            price: Number(e.target.value),
                                        })
                                    }
                                />
                            </label>
                            <button
                                type="button"
                                className="sales-icon"
                                disabled={form.items.length === 1}
                                aria-label={'Remove item ' + (index + 1)}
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
                        Add line item
                    </button>
                    <div className="sales-amount">
                        Estimated total{' '}
                        <strong>
                            {money(formatter, totalOf(form.items), currency)}
                        </strong>
                    </div>
                    <label>
                        Delivery notes and terms
                        <textarea
                            rows={3}
                            maxLength={2500}
                            placeholder="Include milestones, taxes, payment dates or exclusions."
                            value={form.notes}
                            onChange={(e) =>
                                setForm({ ...form, notes: e.target.value })
                            }
                        />
                    </label>
                    <small>
                        Saving creates a new revision of this proposal. Sharing
                        marks it as sent and schedules a follow-up.
                    </small>
                    <div className="sales-end">
                        <button
                            className="sales-btn"
                            type="submit"
                            value="draft"
                            disabled={busy}
                        >
                            Save draft
                        </button>
                        <button
                            className="sales-btn sales-primary"
                            type="submit"
                            value="share"
                            disabled={busy}
                        >
                            <Send />
                            Share for review
                        </button>
                    </div>
                </form>
            ) : (
                <>
                    <div className="sales-document">{paper}</div>
                    {createPortal(
                        <div className="sales-print sales-root">{paper}</div>,
                        document.body,
                    )}
                    {quote?.status === 'Draft' &&
                        c.canManage &&
                        isOpen(l) &&
                        !signed && (
                            <div className="sales-end">
                                <button
                                    className="sales-btn sales-primary"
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
                                    Share for review
                                </button>
                            </div>
                        )}
                    {quote?.status === 'Shared' &&
                        isOpen(l) &&
                        !signed &&
                        !review && (
                            <p className="sales-notice">
                                Shared for review. Use Client preview to record
                                the client’s decision.
                            </p>
                        )}
                    {quote?.status === 'Superseded' && (
                        <p className="sales-notice">
                            A later revision replaced this version.
                        </p>
                    )}
                    {review && (
                        <section className="sales-panel sales-decision">
                            <h3>Review as {l.name}</h3>
                            <p className="sales-help">
                                {expired
                                    ? 'This proposal has expired. Return to the team view to revise it.'
                                    : 'Accepting this proposal opens a project for the agreed work and records your decision.'}
                            </p>
                            {!decline && !expired && stages.length > 1 && (
                                <label>
                                    Which work should we start with?
                                    <select
                                        value={choice}
                                        onChange={(e) =>
                                            setChoice(e.target.value)
                                        }
                                    >
                                        <option value="">
                                            Choose the first priority
                                        </option>
                                        {stages.map(([stage, service]) => (
                                            <option key={stage} value={stage}>
                                                {serviceNames[service]}
                                            </option>
                                        ))}
                                    </select>
                                </label>
                            )}
                            {decline ? (
                                <>
                                    <label>
                                        Feedback
                                        <textarea
                                            rows={3}
                                            maxLength={1000}
                                            value={reason}
                                            onChange={(e) =>
                                                setReason(e.target.value)
                                            }
                                            placeholder="What should change?"
                                        />
                                    </label>
                                    <div className="sales-end">
                                        <button
                                            className="sales-btn"
                                            onClick={() => setDecline(false)}
                                        >
                                            Cancel
                                        </button>
                                        <button
                                            className="sales-btn sales-primary"
                                            disabled={busy}
                                            onClick={() => decide(false)}
                                        >
                                            Decline proposal
                                        </button>
                                    </div>
                                </>
                            ) : (
                                <div className="sales-end">
                                    <button
                                        className="sales-btn"
                                        onClick={() => setDecline(true)}
                                    >
                                        Decline
                                    </button>
                                    <button
                                        className="sales-btn sales-primary"
                                        disabled={busy || expired || !start}
                                        onClick={() => decide(true)}
                                    >
                                        <Check />
                                        Accept proposal
                                    </button>
                                </div>
                            )}
                        </section>
                    )}
                    {l.stage === 'Lost' && (
                        <p className="sales-notice">
                            This enquiry is closed. Reopen it in the pipeline
                            before resuming the proposal.
                        </p>
                    )}
                </>
            )}
            {error && (
                <p role="alert" className="sales-warn">
                    {error}
                </p>
            )}
        </>
    );
}
