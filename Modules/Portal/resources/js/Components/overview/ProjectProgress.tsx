import { useT } from '@/lib/i18n';
import { useState } from 'react';
import { useFormat } from '@/lib/format';
import { Panel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { StatusChip } from '@/components/design-system/Controls';
import { PersonAvatar } from '@/components/design-system/PersonAvatar';
import { SegmentMeter } from '@/components/design-system/charts';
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
    const { t } = useT();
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
                    {t('Where the project is')}
                </span>
            }
            actions={<StatusChip value={t(project.stage)} />}
        >
            <ProjectPhases
                phases={updates.phases}
                selected={selected}
                onSelect={choose}
                canApprove={canApprove}
            />
            {!updates.phases.length && (
                <p className="co-quiet">
                    {t('The team will share project phases here.')}
                </p>
            )}
            <div className="co-progress-line">
                <span>
                    {t(':done of :total tasks complete', {
                        done: f.number(project.tasksDone),
                        total: f.number(project.tasksTotal),
                    })}
                </span>
                <strong>{f.percent(progress)}</strong>
            </div>
            <div
                className="co-meter"
                role="meter"
                aria-label={t('Tasks complete')}
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={Math.round(progress * 100)}
                aria-valuetext={
                    t(':done of :total tasks complete', {
                        done: f.number(project.tasksDone),
                        total: f.number(project.tasksTotal),
                    }) +
                    ' · ' +
                    f.percent(progress)
                }
            >
                <SegmentMeter value={progress * 100} color="var(--ws)" />
            </div>
            <div className="co-lead">
                <PersonAvatar
                    name={project.owner || t('Project team')}
                    size={32}
                />
                <span>
                    <small>{t('Project lead')}</small>
                    <strong>{project.owner || t('Project team')}</strong>
                </span>
                <Link
                    href={url + '?view=messages'}
                    className="v-button v-secondary v-size-sm"
                >
                    <MessageSquare size={15} />
                    {t('Message team')}
                </Link>
            </div>
            {!!updates.milestones?.length && (
                <div className="co-milestones">
                    <strong>{t('Milestones')}</strong>
                    {updates.milestones.map((m) => (
                        <p key={m.id}>
                            {m.name} · {f.date(m.due_on)} ·{' '}
                            {t(m.done_at ? 'Complete' : 'Planned')}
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
                            {history[0].name} ·{' '}
                            {t('Version :version', {
                                version: f.number(history[0].revision),
                            })}
                        </strong>
                        <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => choose(null)}
                        >
                            {t('Close details')}
                        </Button>
                    </div>
                    {history.map((gate, i) => (
                        <div className="co-readonly-scope" key={gate.id}>
                            {i > 0 && (
                                <strong>
                                    {t('Version :version', {
                                        version: f.number(gate.revision),
                                    })}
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
