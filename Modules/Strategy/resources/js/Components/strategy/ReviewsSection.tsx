import { useFormat } from '@/lib/format';
import { Link, router } from '@inertiajs/react';
import { CalendarCheck2, FileText, Plus, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button } from '@/components/design-system/Button';
import { DateField } from '@/components/design-system/DateField';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Panel } from '@/components/design-system/Panel';
import { PersonChip } from '@/components/design-system/PersonChip';
import { SplitPane } from '@/components/design-system/SplitPane';
import { StatusPill } from './StatusPill';
import {
    fmtDate,
    type DirectionData,
    type PlanInfo,
    type StrategyReview,
} from './types';

function kindLabel(kind: string): string {
    if (kind === 'kpi') return 'Indicator';
    if (kind === 'objective') return 'Objective';
    return kind.charAt(0).toUpperCase() + kind.slice(1);
}

export function ReviewsSection({
    data,
    plan,
    base,
    orgSlug,
    selectedId,
    onSelectId,
}: {
    data: DirectionData;
    plan: PlanInfo | null;
    base: string;
    orgSlug: string;
    selectedId: number | null;
    onSelectId: (id: number | null) => void;
}) {
    const formatter = useFormat();
    const [modalOpen, setModalOpen] = useState(false);
    const [title, setTitle] = useState('Q1 2027 Strategy Review');
    const [quarter, setQuarter] = useState('Q1 2027');
    const [scheduledOn, setScheduledOn] = useState(data.today);

    const [decisionDraft, setDecisionDraft] = useState('');
    const [actionTitle, setActionTitle] = useState('');
    const [actionOwner, setActionOwner] = useState('');
    const [actionDue, setActionDue] = useState(data.today);

    const selected: StrategyReview | null =
        data.reviews.find((r) => r.id === selectedId) ??
        data.reviews[0] ??
        null;

    const createReview = (e: FormEvent) => {
        e.preventDefault();
        if (!plan) return;
        router.post(
            `${base}/reviews`,
            {
                plan_id: plan.id,
                title,
                quarter,
                scheduled_on: scheduledOn,
                status: 'scheduled',
                generate_agenda: true,
            },
            { preserveScroll: true, onSuccess: () => setModalOpen(false) },
        );
    };

    const addDecision = (e: FormEvent) => {
        e.preventDefault();
        if (!selected || !decisionDraft.trim()) return;
        router.put(
            `${base}/reviews/${selected.id}`,
            {
                plan_id: selected.planId,
                title: selected.title,
                quarter: selected.quarter,
                scheduled_on: selected.scheduledOn,
                status: selected.status,
                summary: selected.summary,
                agenda: selected.agenda,
                decisions: [
                    ...selected.decisions,
                    { id: `d-${Date.now()}`, text: decisionDraft.trim() },
                ],
                actions: selected.actions,
            },
            { preserveScroll: true, onSuccess: () => setDecisionDraft('') },
        );
    };

    const addAction = (e: FormEvent) => {
        e.preventDefault();
        if (!selected || !actionTitle.trim()) return;
        router.put(
            `${base}/reviews/${selected.id}`,
            {
                plan_id: selected.planId,
                title: selected.title,
                quarter: selected.quarter,
                scheduled_on: selected.scheduledOn,
                status: selected.status,
                summary: selected.summary,
                agenda: selected.agenda,
                decisions: selected.decisions,
                actions: [
                    ...selected.actions,
                    {
                        id: `a-${Date.now()}`,
                        title: actionTitle.trim(),
                        owner: actionOwner.trim() || 'Executive lead',
                        due: actionDue,
                        status: 'open',
                    },
                ],
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setActionTitle('');
                    setActionOwner('');
                },
            },
        );
    };

    const exportDoc = () => {
        if (!selected) return;
        router.post(
            `${base}/reviews/${selected.id}/export`,
            {},
            { preserveScroll: true },
        );
    };

    return (
        <div className="dir-stack">
            <div className="dir-toolbar">
                <div className="dir-row-actions">
                    <span className="dir-lead">
                        Quarterly reviews collect off-track objectives and
                        indicators automatically so leadership can agree next
                        steps.
                    </span>
                    <HelpTip label="Quarterly reviews">
                        Schedule a review each quarter to discuss items needing
                        attention, record decisions, assign follow-up actions,
                        and export a formatted summary to Document Studio.
                    </HelpTip>
                </div>
                {data.canManage && plan && (
                    <Button
                        variant="primary"
                        onClick={() => setModalOpen(true)}
                    >
                        <Plus size={15} /> Schedule review
                    </Button>
                )}
            </div>

            <SplitPane
                id="direction-reviews-split"
                defaultSize={36}
                min={26}
                max={50}
                stackBelow={760}
                startLabel="Reviews"
                endLabel="Review detail"
                start={
                    <Panel title="Quarterly reviews">
                        <div className="dir-feed">
                            {data.reviews.map((rev) => (
                                <button
                                    key={rev.id}
                                    type="button"
                                    className={
                                        'dir-feed-row' +
                                        (selected?.id === rev.id
                                            ? ' is-active'
                                            : '')
                                    }
                                    onClick={() => onSelectId(rev.id)}
                                >
                                    <CalendarCheck2
                                        size={15}
                                        aria-hidden="true"
                                    />
                                    <div className="dir-feed-main">
                                        <strong>{rev.title}</strong>
                                        <small>
                                            {fmtDate(
                                                formatter,
                                                rev.scheduledOn,
                                            )}
                                        </small>
                                    </div>
                                    <StatusPill status={rev.status} />
                                </button>
                            ))}
                        </div>
                    </Panel>
                }
                end={
                    <Panel
                        title={selected?.title ?? 'Review details'}
                        description={
                            selected
                                ? `${selected.quarter} · ${fmtDate(formatter, selected.scheduledOn)}`
                                : undefined
                        }
                        actions={
                            selected ? (
                                <div className="dir-row-actions">
                                    <StatusPill status={selected.status} />
                                    {data.canManage && (
                                        <Button size="sm" onClick={exportDoc}>
                                            <FileText size={13} /> Export to
                                            Studio
                                        </Button>
                                    )}
                                </div>
                            ) : undefined
                        }
                    >
                        {!selected ? (
                            <p className="dir-muted">
                                Select or schedule a quarterly strategy review.
                            </p>
                        ) : (
                            <div className="dir-stack">
                                <div className="dir-row-actions">
                                    <span className="dir-muted">Chair:</span>
                                    <PersonChip
                                        id={selected.chairId ?? undefined}
                                        name={selected.chairName}
                                        full
                                        size={22}
                                    />
                                </div>

                                {selected.exportedDocumentId && (
                                    <div className="dir-well dir-exported">
                                        <span>
                                            Draft ready in Document Studio
                                            (document #
                                            {selected.exportedDocumentId}).
                                        </span>
                                        <Link
                                            href={`/work/${orgSlug}/documents`}
                                            className="v-button v-secondary v-size-sm"
                                        >
                                            Open Studio
                                        </Link>
                                    </div>
                                )}

                                {selected.summary && (
                                    <p className="dir-muted">
                                        {selected.summary}
                                    </p>
                                )}

                                <div className="dir-stack-sm">
                                    <h3 className="dir-subhead">
                                        Agenda ({selected.agenda.length})
                                    </h3>
                                    <div className="dir-feed">
                                        {selected.agenda.length === 0 ? (
                                            <p className="dir-muted">
                                                No at-risk items flagged.
                                            </p>
                                        ) : (
                                            selected.agenda.map((item) => (
                                                <div
                                                    key={item.id}
                                                    className="dir-feed-row"
                                                >
                                                    <div className="dir-feed-main">
                                                        <strong>
                                                            {item.title}
                                                        </strong>
                                                        <small>
                                                            {kindLabel(
                                                                item.kind,
                                                            )}
                                                            {item.notes
                                                                ? ` · ${item.notes}`
                                                                : ''}
                                                        </small>
                                                    </div>
                                                    <StatusPill
                                                        status={item.status}
                                                    />
                                                </div>
                                            ))
                                        )}
                                    </div>
                                </div>

                                <div className="dir-stack-sm">
                                    <h3 className="dir-subhead">
                                        Decisions ({selected.decisions.length})
                                    </h3>
                                    <div className="dir-feed">
                                        {selected.decisions.map((d) => (
                                            <div
                                                key={d.id}
                                                className="dir-feed-row"
                                            >
                                                <strong>{d.text}</strong>
                                            </div>
                                        ))}
                                    </div>
                                    {data.canManage && (
                                        <form
                                            className="dir-row-actions"
                                            onSubmit={addDecision}
                                        >
                                            <input
                                                className="dir-input"
                                                style={{ flex: '1 1 12rem' }}
                                                placeholder="Record a decision…"
                                                value={decisionDraft}
                                                onChange={(e) =>
                                                    setDecisionDraft(
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                            <Button
                                                type="submit"
                                                variant="primary"
                                                size="sm"
                                                disabled={!decisionDraft.trim()}
                                            >
                                                Add decision
                                            </Button>
                                        </form>
                                    )}
                                </div>

                                <div className="dir-stack-sm">
                                    <h3 className="dir-subhead">
                                        Assigned actions (
                                        {selected.actions.length})
                                    </h3>
                                    <div className="dir-feed">
                                        {selected.actions.map((a) => (
                                            <div
                                                key={a.id}
                                                className="dir-feed-row"
                                            >
                                                <div className="dir-feed-main">
                                                    <strong>{a.title}</strong>
                                                    <small>
                                                        {a.owner} · Due{' '}
                                                        {fmtDate(
                                                            formatter,
                                                            a.due,
                                                        )}
                                                    </small>
                                                </div>
                                                <StatusPill status={a.status} />
                                            </div>
                                        ))}
                                    </div>
                                    {data.canManage && (
                                        <form
                                            className="dir-form"
                                            onSubmit={addAction}
                                        >
                                            <div className="dir-form-row">
                                                <input
                                                    className="dir-input"
                                                    placeholder="Action item…"
                                                    value={actionTitle}
                                                    onChange={(e) =>
                                                        setActionTitle(
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                                <input
                                                    className="dir-input"
                                                    placeholder="Owner name"
                                                    value={actionOwner}
                                                    onChange={(e) =>
                                                        setActionOwner(
                                                            e.target.value,
                                                        )
                                                    }
                                                />
                                            </div>
                                            <div className="dir-row-actions">
                                                <DateField
                                                    value={actionDue}
                                                    onChange={setActionDue}
                                                />
                                                <Button
                                                    type="submit"
                                                    variant="primary"
                                                    size="sm"
                                                    disabled={
                                                        !actionTitle.trim()
                                                    }
                                                >
                                                    Assign action
                                                </Button>
                                            </div>
                                        </form>
                                    )}
                                </div>
                            </div>
                        )}
                    </Panel>
                }
            />

            {modalOpen && (
                <div className="dir-modal-wrap">
                    <button
                        type="button"
                        className="dir-backdrop"
                        aria-label="Close"
                        onClick={() => setModalOpen(false)}
                    />
                    <div
                        className="dir-dialog"
                        role="dialog"
                        aria-modal="true"
                        aria-label="Schedule strategy review"
                    >
                        <header className="dir-dialog-head">
                            <h2>Schedule strategy review</h2>
                            <Button
                                variant="icon"
                                size="sm"
                                aria-label="Close"
                                onClick={() => setModalOpen(false)}
                            >
                                <X size={15} />
                            </Button>
                        </header>
                        <form className="dir-form" onSubmit={createReview}>
                            <label className="dir-field">
                                Title
                                <input
                                    className="dir-input"
                                    required
                                    value={title}
                                    onChange={(e) => setTitle(e.target.value)}
                                />
                            </label>
                            <div className="dir-form-row">
                                <label className="dir-field">
                                    Quarter
                                    <input
                                        className="dir-input"
                                        required
                                        value={quarter}
                                        onChange={(e) =>
                                            setQuarter(e.target.value)
                                        }
                                    />
                                </label>
                                <label className="dir-field">
                                    Scheduled date
                                    <DateField
                                        value={scheduledOn}
                                        onChange={setScheduledOn}
                                        required
                                    />
                                </label>
                            </div>
                            <p className="dir-muted">
                                {data.suggestedAgenda.length} current at-risk
                                objectives and indicators will be added to the
                                agenda automatically.
                            </p>
                            <footer className="dir-dialog-foot">
                                <Button onClick={() => setModalOpen(false)}>
                                    Cancel
                                </Button>
                                <Button type="submit" variant="primary">
                                    Create review
                                </Button>
                            </footer>
                        </form>
                    </div>
                </div>
            )}
        </div>
    );
}
