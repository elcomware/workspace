import { useFormat } from '@/lib/format';
import {
    ChevronLeft,
    FileText,
    Mail,
    MessageSquare,
    Pencil,
    Phone,
    Plus,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { EnquiryForm } from './directory';
import {
    Avatar,
    Badge,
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
                                Valid until {stamp(formatter, q.validUntil)}
                            </small>
                        </span>
                        <span>
                            <b>{money(formatter, q.total, q.currency)}</b>
                            <Badge value={q.status} />
                        </span>
                    </button>
                );
            })}
        </div>
    );
}

function AccountProgress({ c, l }: { c: Ctx; l: Lead }) {
    const formatter = useFormat();
    const quote = current(c, l);
    const signed = !!l.contractReference;
    const status = signed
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
    const index = signed ? 3 : quote ? 2 : l.stage === 'New' ? 0 : 1;
    return (
        <section className="sales-panel sales-progress">
            <div className="sales-between">
                <h3>{status}</h3>
                <span>
                    {quote
                        ? money(formatter, quote.total, quote.currency)
                        : 'No proposal yet'}
                </span>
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
                            {step}
                        </li>
                    ))}
                </ol>
            )}
            <div className="sales-between">
                <p className="sales-help">
                    {signed
                        ? [
                              'Contract ' + l.contractReference,
                              person(c, l.owner),
                              'Starts ' +
                                  stamp(formatter, l.contractStarts || ''),
                          ].join(' · ')
                        : l.stage === 'Lost'
                          ? 'Reopen the enquiry from the follow-up panel if the client returns.'
                          : [
                                l.nextAction || 'Arrange a conversation',
                                person(c, l.owner),
                                stamp(formatter, l.followUp),
                            ].join(' · ')}
                </p>
                {signed && (
                    <button
                        className="sales-link"
                        onClick={() => c.go('finance')}
                    >
                        Project billing
                    </button>
                )}
            </div>
        </section>
    );
}

export function LeadDetail({ c, l }: { c: Ctx; l: Lead }) {
    const formatter = useFormat();
    const [modal, setModal] = useState<'edit' | 'repeat' | ''>('');
    const quotes = versions(c, l);
    const linked = c.leads.filter(
        (x) => keyFor(x) === keyFor(l) && x.id !== l.id,
    );
    const currentQuote = quotes.find(
        (q) => q.status === 'Draft' || q.status === 'Shared',
    );
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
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
            <div className="sales-head">
                <div className="sales-record-title">
                    <button className="sales-link" onClick={() => c.go(c.view)}>
                        <ChevronLeft />
                        {c.view === 'contacts' ? 'Contacts' : 'Sales pipeline'}
                    </button>
                    <div>
                        <h2>{title(l)}</h2>
                        <p className="sales-help">
                            {l.source} · Received {stamp(formatter, l.created)}
                        </p>
                    </div>
                </div>
                <div className="sales-actions">
                    {c.canManage && (
                        <button
                            className="sales-btn"
                            onClick={() => setModal('edit')}
                        >
                            <Pencil />
                            Edit details
                        </button>
                    )}
                    {c.canManage && (
                        <button
                            className="sales-btn"
                            onClick={() => draftNote(c, l)}
                        >
                            <Mail />
                            Draft outreach
                        </button>
                    )}
                    <button className="sales-btn" onClick={() => c.go('inbox')}>
                        <MessageSquare />
                        Messages
                    </button>
                    {l.projectId ? (
                        <button
                            className="sales-btn sales-primary"
                            onClick={() =>
                                c.go('projects', l.projectId ?? undefined)
                            }
                        >
                            Open project
                        </button>
                    ) : (
                        isOpen(l) && (
                            <button
                                className="sales-btn sales-primary"
                                onClick={() =>
                                    c.go('proposals', currentQuote?.id || l.id)
                                }
                            >
                                <FileText />
                                {currentQuote
                                    ? 'Open proposal'
                                    : 'Create proposal'}
                            </button>
                        )
                    )}
                </div>
            </div>
            <AccountProgress c={c} l={l} />
            <div className="sales-split">
                <div>
                    <section className="sales-panel">
                        <div className="sales-between">
                            <h3>Project brief</h3>
                            <Badge value={l.stage} />
                        </div>
                        <p className="sales-prose">{l.objective}</p>
                        {!!l.requestedOffers.length && (
                            <div className="sales-request">
                                <h3>Selected offers</h3>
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
                                                : 'To price'}
                                        </strong>
                                    </p>
                                ))}
                            </div>
                        )}
                        {!!l.answers.length && (
                            <div className="sales-request">
                                <h3>Brief answers</h3>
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
                                <dt>Service</dt>
                                <dd>{serviceNames[l.service]}</dd>
                            </div>
                            <div>
                                <dt>Project type</dt>
                                <dd>{lookup(goals, l.goal)}</dd>
                            </div>
                            <div>
                                <dt>Budget</dt>
                                <dd>{l.budget || 'To discuss'}</dd>
                            </div>
                            <div>
                                <dt>Timeframe</dt>
                                <dd>{lookup(timeframes, l.timeframe)}</dd>
                            </div>
                        </dl>
                    </section>
                    {quotes.length > 0 && (
                        <section className="sales-panel">
                            <h3>Proposals</h3>
                            <ProposalRows c={c} quotes={quotes} />
                        </section>
                    )}
                    <section className="sales-panel">
                        <h3>Internal activity</h3>
                        {c.canManage && (
                            <form onSubmit={note} className="sales-note">
                                <textarea
                                    aria-label="Activity note"
                                    rows={3}
                                    name="note"
                                    placeholder="What did you learn? Record a decision or next step."
                                    required
                                    maxLength={1600}
                                />
                                <div className="sales-between">
                                    <select
                                        aria-label="Activity type"
                                        name="kind"
                                    >
                                        {[
                                            'Note',
                                            'Call',
                                            'Meeting',
                                            'Email',
                                            'WhatsApp',
                                        ].map((s) => (
                                            <option key={s}>{s}</option>
                                        ))}
                                    </select>
                                    <button
                                        className="sales-btn"
                                        disabled={saving}
                                    >
                                        Log activity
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
                        <h3>Contact</h3>
                        <p className="sales-person">
                            <Avatar name={l.name} />
                            <strong>{l.name}</strong>
                        </p>
                        <p className="sales-person">
                            {l.preferred === 'email' ? <Mail /> : <Phone />}
                            {lookup(channels, l.preferred)}
                        </p>
                        <p>{l.contact}</p>
                        {c.canManage && (
                            <button
                                className="sales-link"
                                onClick={() => setModal('repeat')}
                            >
                                <Plus />
                                Another enquiry
                            </button>
                        )}
                        {linked.length > 0 && (
                            <div className="sales-related">
                                <small>Other enquiries</small>
                                {linked.map((item) => (
                                    <button
                                        className="sales-link"
                                        key={item.id}
                                        onClick={() => c.go(c.view, item.id)}
                                    >
                                        {serviceNames[item.service]} ·{' '}
                                        {stamp(formatter, item.created)}
                                    </button>
                                ))}
                            </div>
                        )}
                    </section>
                    {l.stage !== 'Won' && c.canManage && (
                        <section className="sales-panel">
                            <h3>Next step</h3>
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
                                    Stage
                                    <select name="stage" defaultValue={l.stage}>
                                        {[
                                            'New',
                                            'Discovery',
                                            'Proposal',
                                            'Lost',
                                        ].map((v) => (
                                            <option key={v}>{v}</option>
                                        ))}
                                    </select>
                                </label>
                                <label>
                                    Owner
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
                                    Next action
                                    <input
                                        maxLength={220}
                                        name="nextAction"
                                        defaultValue={l.nextAction}
                                        placeholder="Discuss the brief with the client"
                                    />
                                </label>
                                <label>
                                    Follow-up date
                                    <input
                                        name="followUp"
                                        type="date"
                                        defaultValue={l.followUp}
                                    />
                                </label>
                                <button className="sales-btn" disabled={saving}>
                                    Save follow-up
                                </button>
                                {error && (
                                    <p role="alert" className="sales-warn">
                                        {error}
                                    </p>
                                )}
                                <small>
                                    Acceptance of a shared proposal moves this
                                    enquiry to Won and signs its contract.
                                </small>
                            </form>
                        </section>
                    )}
                </div>
            </div>
            {modal && (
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
