import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import {
    CalendarDays,
    Check,
    Coins,
    FolderKanban,
    Rocket,
    Trash2,
} from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox, MemberPicker } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { Panel } from '@/components/design-system/Panel';
import { PersonChip } from '@/components/design-system/PersonChip';
import { SegmentMeter } from '@/components/design-system/charts';
import { StatusPill } from './StatusPill';
import {
    fmtDate,
    fmtMoney,
    type DirectionData,
    type InitiativeItem,
    type PlanInfo,
} from './types';

export function InitiativeDetailPanel({
    item,
    data,
    plan,
    base,
}: {
    item: InitiativeItem;
    data: DirectionData;
    plan: PlanInfo | null;
    base: string;
}) {
    const formatter = useFormat();
    const { t, tc } = useT();
    const [title, setTitle] = useState(item.title);
    const [desc, setDesc] = useState(item.description);
    const [objectiveId, setObjectiveId] = useState(String(item.objectiveId));
    const [ownerId, setOwnerId] = useState(String(item.ownerId));
    const [projectId, setProjectId] = useState(
        item.projectId ? String(item.projectId) : '',
    );
    const [status, setStatus] = useState(item.status);
    const [health, setHealth] = useState(item.health);
    const [budget, setBudget] = useState(String(item.budget));
    const [spent, setSpent] = useState(String(item.spent));
    const [startsOn, setStartsOn] = useState(item.startsOn ?? data.today);
    const [endsOn, setEndsOn] = useState(item.endsOn ?? data.today);
    const [progress, setProgress] = useState(String(item.progress));
    const [valueScore, setValueScore] = useState(String(item.valueScore));
    const [effortScore, setEffortScore] = useState(String(item.effortScore));

    useEffect(() => {
        setTitle(item.title);
        setDesc(item.description);
        setObjectiveId(String(item.objectiveId));
        setOwnerId(String(item.ownerId));
        setProjectId(item.projectId ? String(item.projectId) : '');
        setStatus(item.status);
        setHealth(item.health);
        setBudget(String(item.budget));
        setSpent(String(item.spent));
        setStartsOn(item.startsOn ?? data.today);
        setEndsOn(item.endsOn ?? data.today);
        setProgress(String(item.progress));
        setValueScore(String(item.valueScore));
        setEffortScore(String(item.effortScore));
    }, [item, data.today]);

    const canEdit = data.canManage || item.ownerId === data.me;

    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.put(
            `${base}/initiatives/${item.id}`,
            {
                plan_id: plan?.id ?? item.planId,
                objective_id: Number(objectiveId),
                owner_id: Number(ownerId),
                project_id: projectId ? Number(projectId) : null,
                title,
                description: desc,
                status,
                health,
                budget: Number(budget),
                spent: Number(spent),
                starts_on: startsOn || null,
                ends_on: endsOn || null,
                progress: Number(progress),
                value_score: Number(valueScore),
                effort_score: Number(effortScore),
            },
            { preserveScroll: true },
        );
    };

    const budgetPct =
        item.budget > 0
            ? Math.min(100, Math.round((item.spent / item.budget) * 100))
            : 0;

    return (
        <Panel
            className="dir-side dir-initiative-detail"
            data-workspace="operations"
            aria-label={t('Initiative details')}
            title={
                <>
                    <span className="v-icon-tile is-sm">
                        <Rocket size={17} aria-hidden />
                    </span>
                    <span>{item.title}</span>
                </>
            }
            description={
                <span className="dir-initiative-owner-summary">
                    <span>
                        {t('Supports: :objective', {
                            objective: item.objectiveTitle,
                        })}
                    </span>
                    <PersonChip
                        id={item.ownerId}
                        name={item.ownerName}
                        full
                        size={24}
                    />
                </span>
            }
            actions={<StatusPill status={item.health} />}
        >
            <div className="dir-threshold-strip dir-initiative-metrics">
                <div className="dir-stat-mini">
                    <small>{t('Progress')}</small>
                    <strong className="dir-num">
                        {formatter.percent(item.progress / 100)}
                    </strong>
                </div>
                <div className="dir-stat-mini">
                    <small>{t('Value')}</small>
                    <strong className="dir-num">
                        {formatter.number(item.valueScore, 0)}/5
                    </strong>
                </div>
                <div className="dir-stat-mini">
                    <small>{t('Effort')}</small>
                    <strong className="dir-num">
                        {formatter.number(item.effortScore, 0)}/5
                    </strong>
                </div>
                <div className="dir-stat-mini">
                    <small>{t('Budget used')}</small>
                    <strong className="dir-num">
                        {formatter.percent(budgetPct / 100)}
                    </strong>
                </div>
            </div>

            {item.projectHealth && (
                <div className="dir-well dir-stack-sm dir-initiative-project">
                    <div className="dir-initiative-project-row">
                        <span
                            className="v-icon-tile"
                            data-workspace="operations"
                        >
                            <FolderKanban size={19} aria-hidden />
                        </span>
                        <span className="dir-initiative-project-copy">
                            <strong>
                                {item.projectHealth.code} —{' '}
                                {item.projectHealth.name}
                            </strong>
                            <small>
                                {t('Linked Delivery project')} ·{' '}
                                {item.projectHealth.client} ·{' '}
                                {t(':count of :total tasks done', {
                                    count: item.projectHealth.tasksDone,
                                    total: item.projectHealth.tasksTotal,
                                })}
                                {item.projectHealth.overdueTasks > 0
                                    ? ' · ' +
                                      tc(
                                          ':count overdue task|:count overdue tasks',
                                          item.projectHealth.overdueTasks,
                                      )
                                    : ''}
                            </small>
                        </span>
                        <StatusPill status={item.projectHealth.health} />
                    </div>
                    <div className="dir-initiative-project-meter">
                        <SegmentMeter
                            continuous
                            value={item.projectHealth.progressPercent}
                        />
                        <strong className="dir-num">
                            {formatter.percent(
                                item.projectHealth.progressPercent / 100,
                            )}
                        </strong>
                    </div>
                </div>
            )}

            <div className="dir-well dir-initiative-budget">
                <div className="dir-stack-sm">
                    <span className="dir-subhead">
                        <span
                            className="v-icon-tile is-sm"
                            data-workspace="operations"
                        >
                            <Coins size={16} aria-hidden />
                        </span>
                        {t('Budget and schedule')}
                    </span>
                    <div className="dir-initiative-amount dir-num">
                        <strong>
                            {fmtMoney(formatter, item.spent, data.currency)}
                        </strong>
                        <small>
                            {t('of :total', {
                                total: fmtMoney(
                                    formatter,
                                    item.budget,
                                    data.currency,
                                ),
                            })}{' '}
                            ({formatter.percent(budgetPct / 100)})
                        </small>
                    </div>
                    <SegmentMeter
                        continuous
                        value={budgetPct}
                        color={
                            budgetPct > 95 ? 'var(--danger)' : 'var(--accent)'
                        }
                    />
                </div>
                <div className="dir-initiative-dates">
                    <CalendarDays size={15} aria-hidden />
                    <small>
                        {fmtDate(formatter, item.startsOn)} –{' '}
                        {fmtDate(formatter, item.endsOn)}
                    </small>
                </div>
            </div>

            {canEdit && (
                <form
                    className="dir-form dir-initiative-fields"
                    onSubmit={submit}
                >
                    <label className="dir-field dir-initiative-field-title">
                        {t('Title')}
                        <input
                            className="dir-input"
                            required
                            value={title}
                            onChange={(e) => setTitle(e.target.value)}
                        />
                    </label>
                    <div className="dir-field dir-initiative-field-owner">
                        <span>{t('Owner')}</span>
                        <MemberPicker
                            label={t('Owner')}
                            value={ownerId}
                            members={data.members}
                            onChange={setOwnerId}
                        />
                    </div>
                    <label className="dir-field dir-initiative-field-description">
                        {t('Description')}
                        <textarea
                            className="dir-textarea"
                            rows={2}
                            value={desc}
                            onChange={(e) => setDesc(e.target.value)}
                        />
                    </label>
                    <div className="dir-field dir-initiative-field-project">
                        <span>{t('Delivery project link')}</span>
                        <Combobox
                            label={t('Delivery project')}
                            value={projectId}
                            options={[
                                { value: '', label: t('None (standalone)') },
                                ...data.deliveryProjects.map((p) => ({
                                    value: String(p.id),
                                    label: `${p.code} — ${p.name} (${p.progressPercent}%)`,
                                })),
                            ]}
                            onChange={setProjectId}
                        />
                    </div>
                    <div className="dir-field dir-initiative-field-objective">
                        <span>{t('Objective')}</span>
                        <Combobox
                            label={t('Objective')}
                            value={objectiveId}
                            options={data.objectives.map((o) => ({
                                value: String(o.id),
                                label: o.title,
                            }))}
                            onChange={setObjectiveId}
                        />
                    </div>
                    <div className="dir-field dir-initiative-field-status">
                        <span>{t('Status')}</span>
                        <Combobox
                            label={t('Status')}
                            value={status}
                            options={[
                                { value: 'proposed', label: t('Proposed') },
                                {
                                    value: 'active',
                                    label: t('Strategy status: active'),
                                },
                                { value: 'on_hold', label: t('On hold') },
                                {
                                    value: 'completed',
                                    label: t('Strategy status: completed'),
                                },
                                {
                                    value: 'cancelled',
                                    label: t('Cancelled'),
                                },
                            ]}
                            onChange={setStatus}
                        />
                    </div>
                    <label className="dir-field dir-initiative-field-progress">
                        {t('Progress (%)')}
                        <input
                            className="dir-input"
                            type="number"
                            min={0}
                            max={100}
                            value={progress}
                            onChange={(e) => setProgress(e.target.value)}
                        />
                    </label>
                    <div className="dir-field dir-initiative-field-health">
                        <span>{t('Health')}</span>
                        <Combobox
                            label={t('Health')}
                            value={health}
                            options={[
                                { value: 'on_track', label: t('On track') },
                                { value: 'at_risk', label: t('At risk') },
                                {
                                    value: 'off_track',
                                    label: t('Off track'),
                                },
                                {
                                    value: 'completed',
                                    label: t('Strategy status: completed'),
                                },
                            ]}
                            onChange={setHealth}
                        />
                    </div>
                    <label className="dir-field dir-initiative-field-budget">
                        {t('Budget')} ({data.currency})
                        <input
                            className="dir-input"
                            type="number"
                            min={0}
                            step="any"
                            value={budget}
                            onChange={(e) => setBudget(e.target.value)}
                        />
                    </label>
                    <label className="dir-field dir-initiative-field-spent">
                        {t('Spent')} ({data.currency})
                        <input
                            className="dir-input"
                            type="number"
                            min={0}
                            step="any"
                            value={spent}
                            onChange={(e) => setSpent(e.target.value)}
                        />
                    </label>
                    <label className="dir-field dir-initiative-field-start">
                        {t('Start date')}
                        <DateField
                            label={t('Start date')}
                            value={startsOn}
                            onChange={setStartsOn}
                        />
                    </label>
                    <label className="dir-field dir-initiative-field-end">
                        {t('End date')}
                        <DateField
                            label={t('End date')}
                            value={endsOn}
                            onChange={setEndsOn}
                        />
                    </label>
                    <label className="dir-field dir-initiative-field-value">
                        {t('Value (1 to 5)')}
                        <input
                            className="dir-input"
                            type="number"
                            min={1}
                            max={5}
                            value={valueScore}
                            onChange={(e) => setValueScore(e.target.value)}
                        />
                    </label>
                    <label className="dir-field dir-initiative-field-effort">
                        {t('Effort (1 to 5)')}
                        <input
                            className="dir-input"
                            type="number"
                            min={1}
                            max={5}
                            value={effortScore}
                            onChange={(e) => setEffortScore(e.target.value)}
                        />
                    </label>
                    <div className="dir-row-actions dir-initiative-actions">
                        <Button type="submit" variant="primary" size="sm">
                            <Check size={14} aria-hidden /> {t('Save changes')}
                        </Button>
                        {data.canManage && (
                            <Button
                                variant="danger"
                                size="sm"
                                onClick={() =>
                                    router.delete(
                                        `${base}/initiatives/${item.id}`,
                                        {
                                            preserveScroll: true,
                                        },
                                    )
                                }
                            >
                                <Trash2 size={13} /> {t('Delete')}
                            </Button>
                        )}
                    </div>
                </form>
            )}
        </Panel>
    );
}
