import { useState } from 'react';
import { useFormat } from '@/lib/format';
import { Panel } from '@/components/v11/Panel';
import { Button } from '@/components/v11/Button';
import { StatusChip } from '@/components/v11/Controls';
import { PersonAvatar } from '@/components/v11/PersonAvatar';
import { SegmentMeter } from '@/components/v11/charts';
import { ProjectPhases } from './ProjectPhases';
import { Link } from '@inertiajs/react';
import { Flag, MessageSquare } from 'lucide-react';
import { GateScope, GateReview, type Updates } from '../ProjectUpdates';
import type { Summary } from '../ClientShell';
export function ProjectProgress({
    project,
    updates,
    url,
    canApprove,
}: {
    project: Summary;
    updates: Updates;
    url: string;
    canApprove: boolean;
}) {
    const f = useFormat();
    const [selected, select] = useState<number | null>(() =>
        typeof window === 'undefined'
            ? null
            : Number(new URL(window.location.href).searchParams.get('phase')) ||
              null,
    );
    function choose(id: number | null) {
        select(id);
        const location = new URL(window.location.href);
        if (id === null) location.searchParams.delete('phase');
        else location.searchParams.set('phase', String(id));
        window.history.replaceState(window.history.state, '', location);
    }
    const history = updates.phases.find(([g]) => g.id === selected);
    const progress = project.tasksTotal
        ? project.tasksDone / project.tasksTotal
        : 0;
    return (
        <Panel
            title={
                <span className="co-panel-title">
                    <span className="v-icon-tile">
                        <Flag size={18} />
                    </span>
                    Where the project is
                </span>
            }
            actions={<StatusChip value={project.stage} />}
        >
            <ProjectPhases
                phases={updates.phases}
                selected={selected}
                onSelect={choose}
                canApprove={canApprove}
            />
            {!updates.phases.length && (
                <p className="co-quiet">
                    The team will share project phases here.
                </p>
            )}
            <div className="co-progress-line">
                <span>
                    {f.number(project.tasksDone)} of{' '}
                    {f.number(project.tasksTotal)} tasks complete
                </span>
                <strong>{f.percent(progress)}</strong>
            </div>
            <div
                className="co-meter"
                role="meter"
                aria-label="Tasks complete"
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={Math.round(progress * 100)}
                aria-valuetext={
                    f.number(project.tasksDone) +
                    ' of ' +
                    f.number(project.tasksTotal) +
                    ' tasks complete · ' +
                    f.percent(progress)
                }
            >
                <SegmentMeter value={progress * 100} color="var(--ws)" />
            </div>
            <div className="co-lead">
                <PersonAvatar
                    name={project.owner || 'Project team'}
                    size={32}
                />
                <span>
                    <small>Project lead</small>
                    <strong>{project.owner || 'Project team'}</strong>
                </span>
                <Link
                    href={url + '?view=messages'}
                    className="v-button v-secondary v-size-sm"
                >
                    <MessageSquare size={15} />
                    Message team
                </Link>
            </div>
            {!!updates.milestones?.length && (
                <div className="co-milestones">
                    <strong>Milestones</strong>
                    {updates.milestones.map((m) => (
                        <p key={m.id}>
                            {m.name} · {f.date(m.due_on)} ·{' '}
                            {m.done_at ? 'Complete' : 'Planned'}
                        </p>
                    ))}
                </div>
            )}
            {history && (
                <div
                    className="co-phase-detail"
                    id={'phase-details-' + history[0].id}
                >
                    <div className="co-progress-line">
                        <strong>
                            {history[0].name} · Version{' '}
                            {f.number(history[0].revision)}
                        </strong>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => choose(null)}
                        >
                            Close details
                        </Button>
                    </div>
                    {history.map((gate, i) => (
                        <div className="co-readonly-scope" key={gate.id}>
                            {i > 0 && (
                                <strong>
                                    Version {f.number(gate.revision)}
                                </strong>
                            )}
                            <GateScope gate={gate} />
                            <GateReview gate={gate} />
                        </div>
                    ))}
                </div>
            )}
        </Panel>
    );
}
