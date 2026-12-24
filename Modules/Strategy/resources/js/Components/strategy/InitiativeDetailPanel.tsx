import { useFormat } from '@/lib/format';
import { router } from '@inertiajs/react';
import { FolderKanban, Trash2 } from 'lucide-react';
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
            className="dir-side"
            aria-label="Initiative details"
            title={item.title}
            description={`Supports: ${item.objectiveTitle}`}
            actions={<StatusPill status={item.health} />}
        >
            <div className="dir-row-actions">
                <PersonChip
                    id={item.ownerId}
                    name={item.ownerName}
                    full
                    size={22}
                />
            </div>

            <div className="dir-threshold-strip">
                <div className="dir-well dir-stat-mini">
                    <small>Progress</small>
                    <strong className="dir-num">{item.progress}%</strong>
                </div>
                <div className="dir-well dir-stat-mini">
                    <small>Value</small>
                    <strong className="dir-num">{item.valueScore} of 5</strong>
                </div>
                <div className="dir-well dir-stat-mini">
                    <small>Effort</small>
                    <strong className="dir-num">{item.effortScore} of 5</strong>
                </div>
                <div className="dir-well dir-stat-mini">
                    <small>Budget used</small>
                    <strong className="dir-num">{budgetPct}%</strong>
                </div>
            </div>

            {item.projectHealth && (
                <div className="dir-well dir-stack-sm">
                    <div className="dir-kr-head">
                        <span className="dir-eyebrow">
                            <FolderKanban size={13} /> Linked Delivery project
                        </span>
                        <StatusPill status={item.projectHealth.health} />
                    </div>
                    <strong>
                        {item.projectHealth.code} — {item.projectHealth.name}
                    </strong>
                    <small className="dir-muted">
                        {item.projectHealth.client} ·{' '}
                        {item.projectHealth.tasksDone} of{' '}
                        {item.projectHealth.tasksTotal} tasks done
                        {item.projectHealth.overdueTasks > 0
                            ? ` · ${item.projectHealth.overdueTasks} overdue`
                            : ''}
                    </small>
                    <SegmentMeter value={item.projectHealth.progressPercent} />
                </div>
            )}

            <div className="dir-well dir-stack-sm">
                <div className="dir-kr-head">
                    <span className="dir-eyebrow">Budget and schedule</span>
                    <small className="dir-muted">
                        {fmtDate(formatter, item.startsOn)} –{' '}
                        {fmtDate(formatter, item.endsOn)}
                    </small>
                </div>
                <div className="dir-kr-head dir-num">
                    <strong>
                        {fmtMoney(formatter, item.spent, data.currency)}
                    </strong>
                    <small className="dir-muted">
                        of {fmtMoney(formatter, item.budget, data.currency)}
                    </small>
                </div>
                <SegmentMeter
                    value={budgetPct}
                    color={budgetPct > 95 ? 'var(--danger)' : 'var(--accent)'}
                />
            </div>

            {canEdit && (
                <form className="dir-form" onSubmit={submit}>
                    <label className="dir-field">
                        Title
                        <input
                            className="dir-input"
                            required
                            value={title}
                            onChange={(e) => setTitle(e.target.value)}
                        />
                    </label>
                    <label className="dir-field">
                        Description
                        <textarea
                            className="dir-textarea"
                            rows={2}
                            value={desc}
                            onChange={(e) => setDesc(e.target.value)}
                        />
                    </label>
                    <div className="dir-form-row">
                        <div className="dir-field">
                            <span>Objective</span>
                            <Combobox
                                label="Objective"
                                value={objectiveId}
                                options={data.objectives.map((o) => ({
                                    value: String(o.id),
                                    label: o.title,
                                }))}
                                onChange={setObjectiveId}
                            />
                        </div>
                        <div className="dir-field">
                            <span>Owner</span>
                            <MemberPicker
                                label="Owner"
                                value={ownerId}
                                members={data.members}
                                onChange={setOwnerId}
                            />
                        </div>
                    </div>
                    <div className="dir-field">
                        <span>Delivery project link</span>
                        <Combobox
                            label="Delivery project"
                            value={projectId}
                            options={[
                                { value: '', label: 'None (standalone)' },
                                ...data.deliveryProjects.map((p) => ({
                                    value: String(p.id),
                                    label: `${p.code} — ${p.name} (${p.progressPercent}%)`,
                                })),
                            ]}
                            onChange={setProjectId}
                        />
                    </div>
                    <div className="dir-form-row">
                        <div className="dir-field">
                            <span>Status</span>
                            <Combobox
                                label="Status"
                                value={status}
                                options={[
                                    { value: 'proposed', label: 'Proposed' },
                                    { value: 'active', label: 'Active' },
                                    { value: 'on_hold', label: 'On hold' },
                                    { value: 'completed', label: 'Completed' },
                                    { value: 'cancelled', label: 'Cancelled' },
                                ]}
                                onChange={setStatus}
                            />
                        </div>
                        <div className="dir-field">
                            <span>Health</span>
                            <Combobox
                                label="Health"
                                value={health}
                                options={[
                                    { value: 'on_track', label: 'On track' },
                                    { value: 'at_risk', label: 'At risk' },
                                    { value: 'off_track', label: 'Off track' },
                                    { value: 'completed', label: 'Completed' },
                                ]}
                                onChange={setHealth}
                            />
                        </div>
                        <label className="dir-field">
                            Progress (%)
                            <input
                                className="dir-input"
                                type="number"
                                min={0}
                                max={100}
                                value={progress}
                                onChange={(e) => setProgress(e.target.value)}
                            />
                        </label>
                    </div>
                    <div className="dir-form-row">
                        <label className="dir-field">
                            Budget ({data.currency})
                            <input
                                className="dir-input"
                                type="number"
                                min={0}
                                step="any"
                                value={budget}
                                onChange={(e) => setBudget(e.target.value)}
                            />
                        </label>
                        <label className="dir-field">
                            Spent ({data.currency})
                            <input
                                className="dir-input"
                                type="number"
                                min={0}
                                step="any"
                                value={spent}
                                onChange={(e) => setSpent(e.target.value)}
                            />
                        </label>
                    </div>
                    <div className="dir-form-row">
                        <label className="dir-field">
                            Start date
                            <DateField
                                value={startsOn}
                                onChange={setStartsOn}
                            />
                        </label>
                        <label className="dir-field">
                            End date
                            <DateField value={endsOn} onChange={setEndsOn} />
                        </label>
                    </div>
                    <div className="dir-form-row">
                        <label className="dir-field">
                            Value (1 to 5)
                            <input
                                className="dir-input"
                                type="number"
                                min={1}
                                max={5}
                                value={valueScore}
                                onChange={(e) => setValueScore(e.target.value)}
                            />
                        </label>
                        <label className="dir-field">
                            Effort (1 to 5)
                            <input
                                className="dir-input"
                                type="number"
                                min={1}
                                max={5}
                                value={effortScore}
                                onChange={(e) => setEffortScore(e.target.value)}
                            />
                        </label>
                    </div>
                    <div className="dir-row-actions">
                        <Button type="submit" variant="primary" size="sm">
                            Save changes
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
                                <Trash2 size={13} /> Delete
                            </Button>
                        )}
                    </div>
                </form>
            )}
        </Panel>
    );
}
