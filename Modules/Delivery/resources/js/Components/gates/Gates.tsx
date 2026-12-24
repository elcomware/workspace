import { Panel as SharedPanel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { toast } from 'sonner';
import { SectionAction } from '@/components/design-system/WorkspaceNav';
import { actionIcons } from '@/components/design-system/actionIcons';
import { RowMenu } from '@/components/design-system/DataTable';
import { SplitPane } from '@/components/design-system/SplitPane';
import { PhaseStrip } from '@/components/design-system/PhaseStrip';
import { MediaPicker } from '@/components/design-system/MediaPicker';
import { Combobox } from '@/components/design-system/Controls';
import { Editor } from '@/components/design-system/OperationsKit';
import { GateEditor } from './GateEditor';
import { ScopeChange } from './ScopeChange';
import { GateCard, History } from './GateCard';
import { Deliverables } from './Deliverables';
import { segments, canRevise, type Edit, type Props } from './model';
import './gates.css';
export type { GateData } from './model';

export default function Gates(props: Props) {
    const { gates, project, send } = props;
    const { phases } = gates;
    const [anchor, menu] = useState<HTMLButtonElement | null>(null);
    const [edit, show] = useState<Edit | null>(null);
    const [scope, request] = useState<{
        edit: Edit;
        summary: string;
        draft?: boolean;
    } | null>(null);
    const [media, pick] = useState<{
        index: number;
        gate: number;
        mode: 'deliver' | 'attach';
    } | null>(null);
    const url = usePage().url;
    const query = new URLSearchParams(url.split('?')[1]);
    const selected = Number(query.get('phase'));
    const chosen =
        phases.find((p) => p.id === selected) ??
        phases.find((p) => p.history[0]?.approval && !p.history[0].response) ??
        phases.find((p) => !p.history[0]?.decision) ??
        phases[0];
    const index = phases.indexOf(chosen);
    const gate = chosen?.history[0];
    const expanded = Number(query.get('deliverable'));
    const can = props.canManage && project.stage !== 'Complete';
    function select(phase: number, item?: number) {
        query.set('phase', String(phase));
        if (item == null) query.delete('deliverable');
        else query.set('deliverable', String(item));
        router.push({
            url: props.base + '?' + query,
            preserveState: true,
            preserveScroll: true,
        });
    }
    function open(mode: Edit['mode'], item?: number) {
        const edit = { index, mode, item };
        if (mode === 'decision' || canRevise(chosen)) {
            show(edit);
            return;
        }
        const name = item == null ? chosen.name : gate.items[item].title;
        const summary = {
            checks: 'Revise required checks',
            remove: 'Remove deliverable',
            phase: 'Re-baseline phase',
            reorder: 'Reorder phase',
            deliverable:
                item == null ? 'Add a deliverable to' : 'Revise deliverable',
        }[mode];
        request({ edit, summary: summary + ' · ' + name });
    }
    const eligible = gates.changes.filter(
        (c) => !chosen?.history.some((g) => g.change_id === c.id),
    );
    return (
        <>
            {can && (
                <SectionAction>
                    <Button
                        variant="primary"
                        aria-haspopup="menu"
                        aria-expanded={!!anchor}
                        onClick={(e) => menu(e.currentTarget)}
                    >
                        <actionIcons.project size={16} />
                        Phase actions
                    </Button>
                </SectionAction>
            )}
            {anchor && (
                <RowMenu
                    anchor={anchor}
                    label="project phases"
                    close={() => menu(null)}
                    actions={[
                        {
                            label: 'Add phase',
                            icon: actionIcons.add,
                            run: () =>
                                show({ mode: 'phase', index: phases.length }),
                        },
                        {
                            label: 'Reorder phases',
                            icon: actionIcons.move,
                            disabled: phases.length < 2,
                            run: () => open('reorder'),
                        },
                        {
                            label: 'Re-baseline phase',
                            icon: actionIcons.reverse,
                            disabled: !chosen,
                            run: () => open('phase'),
                        },
                    ]}
                />
            )}
            {chosen ? (
                <>
                    <PhaseStrip
                        phases={segments(phases)}
                        selected={chosen.id}
                        today={props.today}
                        onSelect={(id) => select(id)}
                    />
                    <SplitPane
                        id="delivery.gates"
                        className="dg-layout"
                        key={chosen.id}
                        defaultSize={67}
                        min={49}
                        max={71}
                        stackBelow={706}
                        startLabel="Deliverables and history"
                        endLabel="Phase review"
                        start={
                            <div className="dg-main">
                                <Deliverables
                                    props={props}
                                    phase={chosen}
                                    index={index}
                                    can={can}
                                    open={open}
                                    expanded={expanded}
                                    expand={(id) => select(chosen.id, id)}
                                    file={(mode, i) =>
                                        pick({ mode, index: i, gate: gate.id })
                                    }
                                />
                                <History phase={chosen} props={props} />
                            </div>
                        }
                        end={
                            <GateCard
                                selected={expanded}
                                phase={chosen}
                                props={props}
                                can={can}
                                open={open}
                            />
                        }
                    />
                </>
            ) : (
                <SharedPanel className="dx-card">
                    <h2>No phases scheduled</h2>
                    <p>
                        Add a phase to define deliverables and review its exit
                        criteria.
                    </p>
                </SharedPanel>
            )}
            {scope &&
                (scope.draft || !eligible.length ? (
                    <ScopeChange
                        project={project}
                        send={send}
                        phase={chosen}
                        summary={scope.summary}
                        close={() => request(null)}
                    />
                ) : (
                    <Editor
                        title="Agreed scope"
                        button="Continue"
                        close={() =>
                            request((current) =>
                                current?.draft ? current : null,
                            )
                        }
                        save={async (form) => {
                            const change = Number(form.get('change'));
                            if (!change) {
                                request({ ...scope, draft: true });
                                return true;
                            }
                            show({ ...scope.edit, change });
                            return true;
                        }}
                    >
                        <div className="v11-fields dg-fields">
                            <p>
                                The client has agreed this scope. Request a
                                change or use a previously approved request to
                                create a new version.
                            </p>
                            <Combobox
                                label="Change request"
                                name="change"
                                options={[
                                    {
                                        value: 0,
                                        label: 'Draft a new change request',
                                    },
                                    ...eligible.map((c) => ({
                                        value: c.id,
                                        label: '#' + c.id + ' ' + c.details,
                                    })),
                                ]}
                            />
                        </div>
                    </Editor>
                ))}
            {edit && (
                <GateEditor {...props} edit={edit} close={() => show(null)} />
            )}
            {media && (
                <MediaPicker
                    modern
                    open
                    title={
                        media.mode === 'deliver'
                            ? 'Deliver a project file to the client'
                            : 'Attach a private file'
                    }
                    spaceKey={gates.space}
                    onClose={() => pick(null)}
                    onSelect={async ([file]) => {
                        if (!file) return;
                        pick(null);
                        const result = await send(
                            '/projects/' + project.id + '/deliver',
                            {
                                ...media,
                                item: file.id,
                            },
                        );
                        if (result === true)
                            toast.success(
                                media.mode === 'deliver'
                                    ? 'Delivered for client review'
                                    : 'Private file attached',
                            );
                        else toast.error(String(result));
                    }}
                />
            )}
        </>
    );
}
