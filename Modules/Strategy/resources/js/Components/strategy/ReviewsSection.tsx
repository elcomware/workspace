import { useFormat } from '@/lib/format';
import { useT, type Translate } from '@/lib/i18n';
import '@Modules/Strategy/resources/css/strategy-reviews.css';
import { Link, router } from '@inertiajs/react';
import {
    CalendarCheck2,
    CheckCircle2,
    FileText,
    Gavel,
    Info,
    ListChecks,
    UserRound,
    X,
} from 'lucide-react';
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

function kindLabel(kind: string, t: Translate): string {
    if (kind === 'kpi') return t('Indicator');
    if (kind === 'objective') return t('Objective');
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
    const { t } = useT();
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
        <div className="dir-stack dir-reviews">
            <Panel
                className="dir-review-toolbar"
                data-workspace="operations"
                title={
                    <>
                        <span className="v-icon-tile is-sm" aria-hidden="true">
                            <CalendarCheck2 size={18} />
                        </span>
                        {t('Quarterly reviews')}
                        <HelpTip label={t('Quarterly reviews')}>
                            {t(
                                'Schedule a review each quarter to discuss items needing attention, record decisions, assign follow-up actions, and export a formatted summary to Document Studio.',
                            )}
                        </HelpTip>
                    </>
                }
                actions={
                    data.canManage &&
                    plan && (
                        <Button
                            variant="primary"
                            size="sm"
                            onClick={() => setModalOpen(true)}
                        >
                            <CalendarCheck2 size={15} /> {t('Schedule review')}
                        </Button>
                    )
                }
            />

            <SplitPane
                id="direction-reviews-split"
                className="dir-reviews-split"
                defaultSize={31}
                min={26}
                max={50}
                stackBelow={760}
                startLabel={t('Reviews')}
                endLabel={t('Review detail')}
                start={
                    <Panel className="dir-review-register">
                        <div className="dir-review-register-head">
                            <strong>{t('Review')}</strong>
                            <strong>{t('Date')}</strong>
                            <strong>{t('Status')}</strong>
                        </div>
                        <div className="dir-review-register-list">
                            {data.reviews.length === 0 && (
                                <p className="dir-muted">
                                    {t('No quarterly reviews yet.')}
                                </p>
                            )}
                            {data.reviews.map((rev) => (
                                <button
                                    key={rev.id}
                                    type="button"
                                    className={
                                        'dir-review-register-row' +
                                        (selected?.id === rev.id
                                            ? ' is-active'
                                            : '')
                                    }
                                    aria-pressed={selected?.id === rev.id}
                                    onClick={() => onSelectId(rev.id)}
                                >
                                    <span className="dir-review-record-title">
                                        <span
                                            className="v-icon-tile is-sm"
                                            data-workspace={
                                                selected?.id === rev.id
                                                    ? 'operations'
                                                    : 'direction'
                                            }
                                            aria-hidden="true"
                                        >
                                            <CalendarCheck2 size={16} />
                                        </span>
                                        <strong>{rev.title}</strong>
                                    </span>
                                    <span className="dir-num">
                                        {fmtDate(formatter, rev.scheduledOn)}
                                    </span>
                                    <StatusPill status={rev.status} />
                                </button>
                            ))}
                        </div>
                    </Panel>
                }
                end={
                    <Panel
                        className="dir-review-detail"
                        data-workspace={
                            selected?.status === 'completed'
                                ? 'delivery'
                                : 'direction'
                        }
                        title={
                            <>
                                <span
                                    className="v-icon-tile"
                                    aria-hidden="true"
                                >
                                    <CalendarCheck2 size={21} />
                                </span>
                                {selected?.title ?? t('Review details')}
                            </>
                        }
                        description={
                            selected ? (
                                <span className="dir-review-date">
                                    {!selected.title.includes(
                                        selected.quarter,
                                    ) && `${selected.quarter} · `}
                                    {fmtDate(formatter, selected.scheduledOn)}{' '}
                                    <StatusPill status={selected.status} />
                                </span>
                            ) : undefined
                        }
                        actions={
                            selected &&
                            data.canManage && (
                                <Button size="sm" onClick={exportDoc}>
                                    <FileText size={14} />{' '}
                                    {t('Export to Studio')}
                                </Button>
                            )
                        }
                    >
                        {!selected ? (
                            <p className="dir-muted">
                                {t(
                                    'Select or schedule a quarterly strategy review.',
                                )}
                            </p>
                        ) : (
                            <div className="dir-review-content">
                                <div className="dir-row-actions dir-review-chair">
                                    <UserRound size={16} aria-hidden="true" />
                                    <span>{t('Chair:')}</span>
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
                                            {t(
                                                'Draft ready in Document Studio (document #:number).',
                                                {
                                                    number: selected.exportedDocumentId,
                                                },
                                            )}
                                        </span>
                                        <Link
                                            href={`/work/${orgSlug}/documents`}
                                            className="v-button v-secondary v-size-sm"
                                        >
                                            {t('Open Studio')}
                                        </Link>
                                    </div>
                                )}
                                {selected.summary && (
                                    <Panel
                                        className="dir-review-inner"
                                        data-workspace="operations"
                                        title={
                                            <>
                                                <span
                                                    className="v-icon-tile is-sm tone-warning"
                                                    aria-hidden="true"
                                                >
                                                    <Info size={16} />
                                                </span>{' '}
                                                {t('Summary')}
                                            </>
                                        }
                                    >
                                        <p className="dir-review-summary">
                                            {selected.summary}
                                        </p>
                                    </Panel>
                                )}

                                <Panel
                                    className="dir-review-inner"
                                    data-workspace="delivery"
                                    title={
                                        <>
                                            <span
                                                className="v-icon-tile is-sm tone-success"
                                                aria-hidden="true"
                                            >
                                                <ListChecks size={16} />
                                            </span>{' '}
                                            {t('Agenda')} (
                                            {selected.agenda.length})
                                        </>
                                    }
                                >
                                    {selected.agenda.length === 0 ? (
                                        <p className="dir-muted">
                                            {t('No at-risk items flagged.')}
                                        </p>
                                    ) : (
                                        <div className="dir-review-agenda">
                                            <div className="dir-review-agenda-head">
                                                <span>#</span>
                                                <span>{t('Agenda item')}</span>
                                                <span>{t('Status')}</span>
                                            </div>
                                            {selected.agenda.map(
                                                (item, index) => (
                                                    <div
                                                        className="dir-review-agenda-row"
                                                        key={item.id}
                                                    >
                                                        <span className="dir-num">
                                                            {index + 1}
                                                        </span>
                                                        <span className="dir-feed-main">
                                                            <strong>
                                                                {item.title}
                                                            </strong>
                                                            <small>
                                                                {kindLabel(
                                                                    item.kind,
                                                                    t,
                                                                )}
                                                                {item.notes
                                                                    ? ` · ${item.notes}`
                                                                    : ''}
                                                            </small>
                                                        </span>
                                                        <StatusPill
                                                            status={item.status}
                                                        />
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                    )}
                                </Panel>

                                <div className="dir-review-followup">
                                    <Panel
                                        className="dir-review-inner dir-review-followup-card"
                                        data-workspace="operations"
                                        title={
                                            <>
                                                <span
                                                    className="v-icon-tile is-sm tone-warning"
                                                    aria-hidden="true"
                                                >
                                                    <Gavel size={16} />
                                                </span>{' '}
                                                {t('Decisions')} (
                                                {selected.decisions.length})
                                            </>
                                        }
                                    >
                                        <div className="dir-review-followup-list">
                                            {selected.decisions.length ===
                                                0 && (
                                                <p className="dir-muted">
                                                    {t(
                                                        'No decisions recorded.',
                                                    )}
                                                </p>
                                            )}
                                            {selected.decisions.map(
                                                (d, index) => (
                                                    <div
                                                        className="dir-review-decision"
                                                        key={d.id}
                                                    >
                                                        <span className="dir-review-number">
                                                            {index + 1}
                                                        </span>
                                                        <span>{d.text}</span>
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                        {data.canManage && (
                                            <form
                                                className="dir-review-decision-form"
                                                onSubmit={addDecision}
                                            >
                                                <input
                                                    className="dir-input"
                                                    aria-label={t(
                                                        'Record a decision…',
                                                    )}
                                                    placeholder={t(
                                                        'Record a decision…',
                                                    )}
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
                                                    disabled={
                                                        !decisionDraft.trim()
                                                    }
                                                >
                                                    {t('Add decision')}
                                                </Button>
                                            </form>
                                        )}
                                    </Panel>
                                    <Panel
                                        className="dir-review-inner dir-review-followup-card"
                                        data-workspace="delivery"
                                        title={
                                            <>
                                                <span
                                                    className="v-icon-tile is-sm tone-success"
                                                    aria-hidden="true"
                                                >
                                                    <CheckCircle2 size={16} />
                                                </span>{' '}
                                                {t('Assigned actions')} (
                                                {selected.actions.length})
                                            </>
                                        }
                                    >
                                        <div className="dir-review-followup-list">
                                            {selected.actions.length === 0 && (
                                                <p className="dir-muted">
                                                    {t('No actions assigned.')}
                                                </p>
                                            )}
                                            {selected.actions.map((a) => (
                                                <div
                                                    className="dir-review-action"
                                                    key={a.id}
                                                >
                                                    <div className="dir-feed-main">
                                                        <strong>
                                                            {a.title}
                                                        </strong>
                                                        <small>
                                                            <UserRound
                                                                size={12}
                                                                aria-hidden="true"
                                                            />
                                                            {a.owner} ·{' '}
                                                            {t('Due')}{' '}
                                                            {fmtDate(
                                                                formatter,
                                                                a.due,
                                                            )}
                                                        </small>
                                                    </div>
                                                    <StatusPill
                                                        status={a.status}
                                                    />
                                                </div>
                                            ))}
                                        </div>
                                        {data.canManage && (
                                            <form
                                                className="dir-review-action-form"
                                                onSubmit={addAction}
                                            >
                                                <label className="dir-field">
                                                    {t('Action item')}
                                                    <input
                                                        className="dir-input"
                                                        placeholder={t(
                                                            'Action item…',
                                                        )}
                                                        value={actionTitle}
                                                        onChange={(e) =>
                                                            setActionTitle(
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                </label>
                                                <label className="dir-field">
                                                    {t('Owner')}
                                                    <input
                                                        className="dir-input"
                                                        placeholder={t(
                                                            'Owner name',
                                                        )}
                                                        value={actionOwner}
                                                        onChange={(e) =>
                                                            setActionOwner(
                                                                e.target.value,
                                                            )
                                                        }
                                                    />
                                                </label>
                                                <label className="dir-field">
                                                    {t('Due date')}
                                                    <DateField
                                                        label={t('Due date')}
                                                        value={actionDue}
                                                        onChange={setActionDue}
                                                    />
                                                </label>
                                                <Button
                                                    type="submit"
                                                    variant="primary"
                                                    size="sm"
                                                    disabled={
                                                        !actionTitle.trim()
                                                    }
                                                >
                                                    {t('Assign action')}
                                                </Button>
                                            </form>
                                        )}
                                    </Panel>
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
                        aria-label={t('Close')}
                        onClick={() => setModalOpen(false)}
                    />
                    <div
                        className="dir-dialog"
                        role="dialog"
                        aria-modal="true"
                        aria-label={t('Schedule strategy review')}
                    >
                        <header className="dir-dialog-head">
                            <h2>{t('Schedule strategy review')}</h2>
                            <Button
                                variant="icon"
                                size="sm"
                                aria-label={t('Close')}
                                onClick={() => setModalOpen(false)}
                            >
                                <X size={15} />
                            </Button>
                        </header>
                        <form className="dir-form" onSubmit={createReview}>
                            <label className="dir-field">
                                {t('Title')}
                                <input
                                    className="dir-input"
                                    required
                                    value={title}
                                    onChange={(e) => setTitle(e.target.value)}
                                />
                            </label>
                            <div className="dir-form-row">
                                <label className="dir-field">
                                    {t('Quarter')}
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
                                    {t('Scheduled date')}
                                    <DateField
                                        value={scheduledOn}
                                        onChange={setScheduledOn}
                                        required
                                    />
                                </label>
                            </div>
                            <p className="dir-muted">
                                {t(
                                    ':count current at-risk objectives and indicators will be added to the agenda automatically.',
                                    { count: data.suggestedAgenda.length },
                                )}
                            </p>
                            <footer className="dir-dialog-foot">
                                <Button onClick={() => setModalOpen(false)}>
                                    {t('Cancel')}
                                </Button>
                                <Button type="submit" variant="primary">
                                    {t('Create review')}
                                </Button>
                            </footer>
                        </form>
                    </div>
                </div>
            )}
        </div>
    );
}
