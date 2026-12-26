import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import {
    ChevronLeft,
    ClipboardList,
    UserRound,
    CalendarClock,
    History,
    BadgeCheck,
    FileText,
    Mail,
    MessageSquare,
    Pencil,
    Phone,
    Plus,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { EnquiryForm, salesStageLabel } from './directory';
import { FixedRequestOrderAction } from './fixed-request-order';
import { DateField } from '@/components/design-system/DateField';
import {
    Avatar,
    Badge,
    Dialog,
    channels,
    current,
    draftNote,
    fieldText,
    goals,
    isOpen,
    keyFor,
    lookup,
    money,
    OwnerOptions,
    person,
    refNo,
    serviceNames,
    stamp,
    timeframes,
    title,
    versions,
    type Ctx,
    type Lead,
    type Quote,
} from './sales-model';

function ProposalRows({ c, quotes }: { c: Ctx; quotes: Quote[] }) {
    const formatter = useFormat();
    const { t } = useT();
    return (
        <div className="sales-quotes">
            {quotes.map((q) => {
                const l = c.leads.find((x) => x.id === q.leadId);
                return (
                    <button key={q.id} onClick={() => c.go('proposals', q.id)}>
                        <FileText />
                        <span>
                            <strong>{q.title}</strong>
                            <small>
                                {l?.organisation || l?.name} · {refNo(q)} ·
                                {t('Valid until')}{' '}
                                {stamp(formatter, q.validUntil)}
                            </small>
                        </span>
                        <span>
                            <b>{money(formatter, q.total, q.currency)}</b>
                            <Badge value={q.status} label={t(q.status)} />
                        </span>
                    </button>
                );
            })}
        </div>
    );
}

function AccountProgress({ c, l }: { c: Ctx; l: Lead }) {
    const formatter = useFormat();
    const { t } = useT();
    const quote = current(c, l);
    const signed = !!l.contractReference;
    const status = !c.salesAccess.proposals
        ? salesStageLabel(l.stage)
        : signed
          ? 'Contract signed'
          : l.stage === 'Lost'
            ? 'Closed'
            : quote?.status === 'Shared'
              ? 'Awaiting decision'
              : quote
                ? 'Draft proposal'
                : l.stage === 'New'
                  ? 'Prospect'
                  : 'Needs review';
    const index =
        signed || l.stage === 'Won'
            ? 3
            : quote || l.stage === 'Proposal'
              ? 2
              : l.stage === 'New'
                ? 0
                : 1;
    return (
        <section className="sales-panel sales-progress" data-workspace="sales">
            <div className="sales-between">
                <h3>
                    <BadgeCheck aria-hidden="true" /> {t(status)}
                </h3>
                {c.salesAccess.proposals && (
                    <span>
                        {quote
                            ? money(formatter, quote.total, quote.currency)
                            : t('No proposal yet')}
                    </span>
                )}
            </div>
            {l.stage !== 'Lost' && (
                <ol>
                    {[
                        'Enquiry',
                        'Review',
                        'Proposal',
                        'Project',
                        'Handover',
                    ].map((step, i) => (
                        <li
                            key={step}
                            aria-current={index === i ? 'step' : undefined}
                            data-done={i < index}
                        >
                            {t(step)}
                        </li>
                    ))}
                </ol>
            )}
            <div className="sales-between">
                <p className="sales-help">
                    {signed
                        ? [
                              t('Contract') + ' ' + l.contractReference,
                              person(c, l.owner),
                              t('Starts') +
                                  ' ' +
                                  stamp(formatter, l.contractStarts || ''),
                          ].join(' · ')
                        : l.stage === 'Lost'
                          ? t('Reopen the enquiry if the client returns.')
                          : [
                                l.nextAction || t('Arrange a conversation'),
                                person(c, l.owner),
                                stamp(formatter, l.followUp),
                            ].join(' · ')}
                </p>
                {signed && (
                    <button
                        className="sales-link"
                        onClick={() => c.go('finance')}
                    >
                        {t('Project billing')}
                    </button>
                )}
            </div>
        </section>
    );
}

export function LeadDetail({ c, l }: { c: Ctx; l: Lead }) {
    const formatter = useFormat();
    const { t } = useT();
    const [modal, setModal] = useState<'edit' | 'repeat' | 'close' | ''>('');
    const [closeReason, setCloseReason] = useState('');
    const [closeNote, setCloseNote] = useState('');
    const [closeError, setCloseError] = useState('');
    const quotes = versions(c, l);
    const linked = c.leads.filter(
        (x) => keyFor(x) === keyFor(l) && x.id !== l.id,
    );
    const currentQuote = quotes.find(
        (q) => q.status === 'Draft' || q.status === 'Shared',
    );
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
    function closeLead(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        setSaving(true);
        setCloseError('');
        c.post(
            '/leads/' + l.id + '/close',
            { reason: closeReason, note: closeNote },
            (ok, err) => {
                setSaving(false);
                if (ok) setModal('');
                else setCloseError(err);
            },
        );
    }
    function saveNext(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        const data = new FormData(e.currentTarget);
        setSaving(true);
        c.post(
            '/leads/' + l.id + '/next-step',
            {
                stage: fieldText(data, 'stage'),
                owner_id: fieldText(data, 'owner'),
                next_action: fieldText(data, 'nextAction'),
                follow_up: fieldText(data, 'followUp'),
            },
            (ok, err) => {
                setSaving(false);
                setError(ok ? '' : err);
            },
        );
    }
    function note(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();
        const form = e.currentTarget;
        const data = new FormData(form);
        const text = fieldText(data, 'note');
        if (!text) return;
        setSaving(true);
        c.post(
            '/leads/' + l.id + '/activities',
            { kind: fieldText(data, 'kind'), note: text },
            (ok, err) => {
                setSaving(false);
                if (ok) form.reset();
                setError(ok ? '' : err);
            },
        );
    }
    return (
        <>
            <div className="sales-head sales-lead-head">
                <div className="sales-record-title">
                    <button className="sales-link" onClick={() => c.go(c.view)}>
                        <ChevronLeft />
                        {t(
                            c.view === 'contacts'
                                ? 'Contacts'
                                : 'Sales pipeline',
                        )}
                    </button>
                    <div>
                        <h2>{title(l)}</h2>
                        <p className="sales-help">
                            {l.source} · {t('Enquiry received')}{' '}
                            {stamp(formatter, l.created)}
                        </p>
                    </div>
                </div>
                <div className="sales-actions">
                    {(l.kind === 'opportunity'
                        ? c.salesAccess.pipelineUpdateLinked
                        : c.salesAccess.pipelineUpdate) && (
                        <button
                            className="sales-btn"
                            onClick={() => setModal('edit')}
                        >
                            <Pencil />
                            {t('Edit details')}
                        </button>
                    )}
                    {c.salesAccess.pipelineDraft && (
                        <button
                            className="sales-btn"
                            onClick={() => draftNote(c, l)}
                        >
                            <Mail />
                            {t('Draft outreach')}
                        </button>
                    )}
                    <button className="sales-btn" onClick={() => c.go('inbox')}>
                        <MessageSquare />
                        {t('Messages')}
                    </button>
                    {c.salesAccess.pipelineClose && isOpen(l) && (
                        <button
                            className="sales-btn sales-close-action"
                            onClick={() => setModal('close')}
                        >
                            {t('Close enquiry')}
                        </button>
                    )}
                    {l.projectId ? (
                        <button
                            className="sales-btn sales-primary"
                            onClick={() =>
                                c.go('projects', l.projectId ?? undefined)
                            }
                        >
                            {t('Open project')}
                        </button>
                    ) : (
                        c.salesAccess.proposals &&
                        isOpen(l) &&
                        (currentQuote || c.salesAccess.proposalsCreate) && (
                            <button
                                className="sales-btn sales-primary"
                                onClick={() =>
                                    c.go('proposals', currentQuote?.id || l.id)
                                }
                            >
                                <FileText />
                                {t(
                                    currentQuote
                                        ? 'Open proposal'
                                        : 'Create proposal',
                                )}
                            </button>
                        )
                    )}
                </div>
            </div>
            <AccountProgress c={c} l={l} />
            <div
                className="sales-split sales-lead-detail"
                data-workspace="sales"
            >
                <div>
                    <section className="sales-panel">
                        <div className="sales-between">
                            <h3 className="sales-detail-heading">
                                <span className="v-icon-tile is-sm">
                                    <ClipboardList aria-hidden="true" />
                                </span>
                                {t('Project brief')}
                            </h3>
                            <Badge
                                value={l.stage}
                                label={t(salesStageLabel(l.stage))}
                            />
                        </div>
                        <p className="sales-prose">{l.objective}</p>
                        {l.fixedRequest && (
                            <div className="sales-request">
                                <h3>{t('Reviewed service request')}</h3>
                                <p>
                                    <span>
                                        {formatter.locale.startsWith('fr')
                                            ? l.fixedRequest.title_fr
                                            : l.fixedRequest.title_en}
                                    </span>
                                    <strong>
                                        {formatter.money(
                                            l.fixedRequest.total,
                                            l.fixedRequest.currency,
                                            l.fixedRequest.minor_units,
                                        )}
                                    </strong>
                                </p>
                                <p>
                                    <span>{t('Before tax')}</span>
                                    <strong>
                                        {formatter.money(
                                            l.fixedRequest.net,
                                            l.fixedRequest.currency,
                                            l.fixedRequest.minor_units,
                                        )}
                                    </strong>
                                </p>
                                <p>
                                    <span>{t('Tax')}</span>
                                    <strong>
                                        {formatter.money(
                                            l.fixedRequest.tax,
                                            l.fixedRequest.currency,
                                            l.fixedRequest.minor_units,
                                        )}
                                    </strong>
                                </p>
                                <details>
                                    <summary>{t('Reviewed scope')}</summary>
                                    <div className="sales-prose">
                                        {formatter.locale.startsWith('fr')
                                            ? l.fixedRequest.scope_fr
                                            : l.fixedRequest.scope_en}
                                    </div>
                                </details>
                                <details>
                                    <summary>
                                        {t('Reviewed terms')} ·{' '}
                                        {l.fixedRequest.terms_version}
                                    </summary>
                                    <div className="sales-prose">
                                        {formatter.locale.startsWith('fr')
                                            ? l.fixedRequest.terms_fr
                                            : l.fixedRequest.terms_en}
                                    </div>
                                </details>
                                <p className="sales-prose">
                                    {t(
                                        'No payment is taken now. This is a request for review, not an accepted order.',
                                    )}
                                </p>
                                <FixedRequestOrderAction
                                    key={l.id}
                                    c={c}
                                    lead={l}
                                />
                            </div>
                        )}
                        {!l.fixedRequest && !!l.requestedOffers.length && (
                            <div className="sales-request">
                                <h3>{t('Selected offers')}</h3>
                                {l.requestedOffers.map((o) => (
                                    <p key={o.id}>
                                        <span>{o.label}</span>
                                        <strong>
                                            {o.price
                                                ? money(
                                                      formatter,
                                                      o.price,
                                                      l.currency,
                                                  )
                                                : t('To price')}
                                        </strong>
                                    </p>
                                ))}
                            </div>
                        )}
                        {!!l.answers.length && (
                            <div className="sales-request">
                                <h3>{t('Brief answers')}</h3>
                                {l.answers.map((a) => (
                                    <p key={a.question}>
                                        <span>{a.question}</span>
                                        <strong>
                                            {typeof a.response === 'string'
                                                ? a.response
                                                : JSON.stringify(a.response)}
                                        </strong>
                                    </p>
                                ))}
                            </div>
                        )}
                        <dl className="sales-grid">
                            <div>
                                <dt>{t('Service')}</dt>
                                <dd>{t(serviceNames[l.service])}</dd>
                            </div>
                            <div>
                                <dt>{t('Project type')}</dt>
                                <dd>{t(lookup(goals, l.goal))}</dd>
                            </div>
                            <div>
                                <dt>{t('Budget')}</dt>
                                <dd>{l.budget || t('To discuss')}</dd>
                            </div>
                            <div>
                                <dt>{t('Timeframe')}</dt>
                                <dd>{t(lookup(timeframes, l.timeframe))}</dd>
                            </div>
                        </dl>
                    </section>
                    {quotes.length > 0 && (
                        <section className="sales-panel">
                            <h3 className="sales-detail-heading">
                                <span className="v-icon-tile is-sm">
                                    <FileText aria-hidden="true" />
                                </span>
                                {t('Proposals')}
                            </h3>
                            <ProposalRows c={c} quotes={quotes} />
                        </section>
                    )}
                    <section className="sales-panel">
                        <h3 className="sales-detail-heading">
                            <span className="v-icon-tile is-sm">
                                <History aria-hidden="true" />
                            </span>
                            {t('Internal activity')}
                        </h3>
                        {c.salesAccess.pipelineLog && (
                            <form onSubmit={note} className="sales-note">
                                <textarea
                                    aria-label={t('Activity note')}
                                    rows={3}
                                    name="note"
                                    placeholder={t(
                                        'What did you learn? Record a decision or next step.',
                                    )}
                                    required
                                    maxLength={1600}
                                />
                                <div className="sales-between">
                                    <select
                                        aria-label={t('Activity type')}
                                        name="kind"
                                    >
                                        {[
                                            'Note',
                                            'Call',
                                            'Meeting',
                                            'Email',
                                            'WhatsApp',
                                        ].map((s) => (
                                            <option key={s} value={s}>
                                                {t(s)}
                                            </option>
                                        ))}
                                    </select>
                                    <button
                                        className="sales-btn"
                                        disabled={saving}
                                    >
                                        {t('Log activity')}
                                    </button>
                                </div>
                            </form>
                        )}
                        <div className="sales-timeline">
                            {l.activities.map((a) => (
                                <article key={a.id}>
                                    <small>
                                        {a.author} · {stamp(formatter, a.at)} ·{' '}
                                        {a.at.slice(11, 16)} UTC
                                    </small>
                                    <p>{a.body}</p>
                                </article>
                            ))}
                        </div>
                    </section>
                </div>
                <div>
                    <section className="sales-panel">
                        <h3 className="sales-detail-heading">
                            <span className="v-icon-tile is-sm">
                                <UserRound aria-hidden="true" />
                            </span>
                            {t('Contact')}
                        </h3>
                        <p className="sales-person">
                            <Avatar name={l.name} />
                            <strong>{l.name}</strong>
                        </p>
                        <p className="sales-person">
                            {l.preferred === 'email' ? <Mail /> : <Phone />}
                            {t(lookup(channels, l.preferred))}
                        </p>
                        <p>{l.contact}</p>
                        {c.salesAccess.pipelineCreate && (
                            <button
                                className="sales-link"
                                onClick={() => setModal('repeat')}
                            >
                                <Plus />
                                {t('Another enquiry')}
                            </button>
                        )}
                        {linked.length > 0 && (
                            <div className="sales-related">
                                <small>{t('Other enquiries')}</small>
                                {linked.map((item) => (
                                    <button
                                        className="sales-link"
                                        key={item.id}
                                        onClick={() => c.go(c.view, item.id)}
                                    >
                                        {t(serviceNames[item.service])} ·{' '}
                                        {stamp(formatter, item.created)}
                                    </button>
                                ))}
                            </div>
                        )}
                    </section>
                    {isOpen(l) &&
                        c.salesAccess.pipelineUpdate &&
                        c.salesAccess.pipelineMove &&
                        c.salesAccess.pipelineFollowUp && (
                            <section className="sales-panel">
                                <h3 className="sales-detail-heading">
                                    <span className="v-icon-tile is-sm">
                                        <CalendarClock aria-hidden="true" />
                                    </span>
                                    {t('Next step')}
                                </h3>
                                <form
                                    className="sales-stack"
                                    key={JSON.stringify([
                                        l.owner,
                                        l.stage,
                                        l.followUp,
                                        l.nextAction,
                                    ])}
                                    onSubmit={saveNext}
                                >
                                    <label>
                                        {t('Stage')}
                                        <select
                                            name="stage"
                                            defaultValue={l.stage}
                                        >
                                            {[
                                                'New',
                                                'Discovery',
                                                'Proposal',
                                            ].map((v) => (
                                                <option key={v} value={v}>
                                                    {t(v)}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                    <label>
                                        {t('Owner')}
                                        <select
                                            name="owner"
                                            defaultValue={
                                                l.owner || c.currentMemberId
                                            }
                                        >
                                            <OwnerOptions members={c.members} />
                                        </select>
                                    </label>
                                    <label>
                                        {t('Next action')}
                                        <input
                                            maxLength={220}
                                            name="nextAction"
                                            defaultValue={l.nextAction}
                                            placeholder={t(
                                                'Discuss the brief with the client',
                                            )}
                                        />
                                    </label>
                                    <label>
                                        {t('Follow-up date')}
                                        <DateField
                                            name="followUp"
                                            label={t('Follow-up date')}
                                            defaultValue={l.followUp}
                                        />
                                    </label>
                                    <button
                                        className="sales-btn"
                                        disabled={saving}
                                    >
                                        {t('Save follow-up')}
                                    </button>
                                    {error && (
                                        <p role="alert" className="sales-warn">
                                            {error}
                                        </p>
                                    )}
                                    <small>
                                        {t(
                                            'Acceptance of a shared proposal moves this enquiry to Won and signs its contract.',
                                        )}
                                    </small>
                                </form>
                            </section>
                        )}
                </div>
            </div>
            {c.salesAccess.pipelineMove && l.stage === 'Lost' && (
                <section className="sales-panel">
                    <h3>{t('Closed enquiry')}</h3>
                    <button
                        className="sales-btn"
                        disabled={saving}
                        onClick={() => {
                            setSaving(true);
                            c.post(
                                '/leads/' + l.id + '/stage',
                                { stage: 'New' },
                                (ok, err) => {
                                    setSaving(false);
                                    setError(ok ? '' : err);
                                },
                            );
                        }}
                    >
                        {t('Reopen enquiry')}
                    </button>
                    {error && <p role="alert">{error}</p>}
                </section>
            )}
            {modal === 'close' && (
                <Dialog
                    label={t('Close enquiry')}
                    closeLabel={t('Close')}
                    close={() => {
                        if (!saving) setModal('');
                    }}
                >
                    <form
                        className="sales-stack sales-close-form"
                        onSubmit={closeLead}
                    >
                        <p>
                            <strong>{title(l)}</strong> ·{' '}
                            <Badge
                                value={l.stage}
                                label={t(salesStageLabel(l.stage))}
                            />{' '}
                            →{' '}
                            <Badge
                                value="Lost"
                                label={t(salesStageLabel('Lost'))}
                            />
                        </p>
                        <p className="sales-help">
                            {t(
                                'Keep the enquiry’s history and close active follow-up.',
                            )}
                        </p>
                        <label>
                            {t('Reason')}
                            <select
                                required
                                value={closeReason}
                                onChange={(e) => setCloseReason(e.target.value)}
                            >
                                <option value="">{t('Select a reason')}</option>
                                <option value="not_fit">
                                    {t('Our decline / not a fit')}
                                </option>
                                <option value="client_declined">
                                    {t('Client declined')}
                                </option>
                                <option value="withdrawn">
                                    {t('Withdrawn or no response')}
                                </option>
                                <option value="other">
                                    {t('Duplicate / other')}
                                </option>
                            </select>
                        </label>
                        <label>
                            {t('Internal note (optional)')}
                            <textarea
                                rows={3}
                                maxLength={1200}
                                value={closeNote}
                                onChange={(e) => setCloseNote(e.target.value)}
                            />
                        </label>
                        {closeError && (
                            <p role="alert" className="sales-warn">
                                {closeError}
                            </p>
                        )}
                        <div className="sales-end">
                            <button
                                type="button"
                                className="sales-btn"
                                disabled={saving}
                                onClick={() => setModal('')}
                            >
                                {t('Cancel')}
                            </button>
                            <button
                                className="sales-btn sales-close-action"
                                disabled={saving || !closeReason}
                            >
                                {t('Close enquiry')}
                            </button>
                        </div>
                    </form>
                </Dialog>
            )}
            {(modal === 'edit' || modal === 'repeat') && (
                <EnquiryForm
                    c={c}
                    lead={l}
                    repeat={modal === 'repeat'}
                    close={() => setModal('')}
                />
            )}
        </>
    );
}
