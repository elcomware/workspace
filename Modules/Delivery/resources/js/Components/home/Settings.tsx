import { useFormat } from '@/lib/format';
import { Panel as SharedPanel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { Templates } from './Templates';
import {
    InlineText,
    MemberPicker,
    StatusChip,
    saveWithUndo,
} from '@/components/design-system/Controls';
import { useState, type FormEvent } from 'react';
import { DateField } from '@/components/design-system/DateField';
import { date, phases } from '../delivery/desk-model';
import { cash, type Selected } from './model';
import { Link } from '@inertiajs/react';
import { SectionAction } from '@/components/design-system/WorkspaceNav';
import { Editor } from '@/components/design-system/OperationsKit';
import { toast } from 'sonner';
import { Charter, Dates } from './Charter';
export default function Settings(p: Selected) {
    const formatter = useFormat();
    const project = p.project;
    const [template, setTemplate] = useState(false);
    const saveTemplate = async (data: Record<string, unknown>) => {
        const r = await p.send('/projects/' + project.id + '/records', data);
        if (typeof r === 'string') throw Error(r);
        if (r) toast.success('Template saved');
        return r;
    };
    const access = (open: boolean) =>
        p.send('/desk/projects/' + p.id + '/client-access', { open });

    const [message, setMessage] = useState('');
    const [saving, setSaving] = useState(false);
    const { baseline, closure } = (p.control ?? {}) as {
        baseline?: {
            start: string;
            finish: string;
            sponsor: string;
            outcome: string;
            acceptance: string;
            budget: number;
            quality: number;
        };
        closure?: {
            date: string;
            recipient: string;
            lessons: string;
            handover: string;
        };
    };
    const submit = (op: string) => async (e: FormEvent<HTMLFormElement>) => {
        e.preventDefault();
        const f = new FormData(e.currentTarget);
        setSaving(true);
        const result = await p.send(
            '/projects/' + project.id + '/control/' + op,
            Object.fromEntries(f),
        );
        setSaving(false);
        setMessage(result === true ? 'Saved' : String(result));
    };
    const locked = !p.canManage || project.stage === 'Complete' || saving;
    const team = project.team ?? [];
    function update(
        key: string,
        value: string | string[],
        previous: string | string[],
        label: string,
    ) {
        const save = (v: string | string[]) =>
            p.send('/desk/projects/' + project.id, { inline: true, [key]: v });
        void saveWithUndo(
            label,
            () => save(value),
            () => save(previous),
        );
    }
    return (
        <>
            {p.canManage && (
                <SectionAction>
                    <Button variant="primary" onClick={() => setTemplate(true)}>
                        Save template
                    </Button>
                </SectionAction>
            )}
            {template && (
                <Editor
                    title="Save matrix template"
                    button="Save template"
                    close={() => setTemplate(false)}
                    save={(f) => saveTemplate({ template: f.get('template') })}
                >
                    <label className="v11-field">
                        Template name
                        <input required name="template" maxLength={100} />
                    </label>
                </Editor>
            )}
            {message && <p role="status">{message}</p>}
            <div className="dx-grid">
                <div className="dx-stack">
                    <SharedPanel className="dx-card">
                        <h2>General</h2>
                        <div className="v11-field">
                            Project name
                            <InlineText
                                label="Project name"
                                value={project.name}
                                disabled={locked}
                                required
                                onChange={(v) =>
                                    update(
                                        'name',
                                        v,
                                        project.name,
                                        'Project name',
                                    )
                                }
                            />
                        </div>
                        <div className="v11-field">
                            Scope
                            <InlineText
                                multiline
                                label="Scope"
                                value={project.description}
                                disabled={locked}
                                onChange={(v) =>
                                    update(
                                        'description',
                                        v,
                                        project.description,
                                        'Scope',
                                    )
                                }
                            />
                        </div>
                        <div className="dx-grid">
                            <div className="v11-field">
                                Stage
                                <StatusChip
                                    label="Stage"
                                    options={phases.filter(
                                        (s) =>
                                            s !== 'Complete' ||
                                            s === project.stage,
                                    )}
                                    disabled={locked}
                                    value={project.stage}
                                    onChange={(v) =>
                                        update(
                                            'stage',
                                            v,
                                            project.stage,
                                            'Stage',
                                        )
                                    }
                                />
                            </div>
                            <div className="v11-field">
                                Delivery
                                {baseline ? (
                                    <span title="Adjust the agreed date with a change request">
                                        {date(formatter, project.due)}
                                    </span>
                                ) : (
                                    <DateField
                                        label="Delivery"
                                        disabled={locked}
                                        value={project.due}
                                        onChange={(v) =>
                                            update(
                                                'ends',
                                                v,
                                                project.due,
                                                'Delivery date',
                                            )
                                        }
                                    />
                                )}
                            </div>
                        </div>
                    </SharedPanel>
                    <SharedPanel className="dx-card">
                        <h2>Team</h2>
                        <div className="v11-field">
                            Project lead
                            <MemberPicker
                                required
                                label="Project lead"
                                members={p.members}
                                value={project.owner}
                                disabled={locked}
                                onChange={(v) =>
                                    update(
                                        'manager_id',
                                        v,
                                        project.owner,
                                        'Project lead',
                                    )
                                }
                            />
                        </div>
                        <div className="dx-row">
                            {p.members.map((m) => (
                                <label className="dx-row" key={m.id}>
                                    <input
                                        type="checkbox"
                                        checked={
                                            team.includes(m.id) ||
                                            project.owner === m.id
                                        }
                                        disabled={
                                            locked || m.id === project.owner
                                        }
                                        onChange={(e) =>
                                            update(
                                                'team',
                                                e.target.checked
                                                    ? [...team, m.id]
                                                    : team.filter(
                                                          (i) => i !== m.id,
                                                      ),
                                                team,
                                                'Team',
                                            )
                                        }
                                    />
                                    {m.name}
                                </label>
                            ))}
                        </div>
                    </SharedPanel>
                </div>
                <div className="dx-stack">
                    <SharedPanel className="dx-card">
                        <h3>Project charter</h3>
                        {baseline ? (
                            <>
                                <strong>
                                    {baseline.sponsor} · Original baseline
                                </strong>
                                <p>
                                    {date(formatter, baseline.start, true)} –{' '}
                                    {date(formatter, baseline.finish, true)}
                                </p>
                                <p>
                                    {cash(
                                        formatter,
                                        baseline.budget,
                                        p.organization.currency,
                                    )}{' '}
                                    · {baseline.quality}% quality target
                                </p>
                                <h4>Outcome</h4>
                                <p>{baseline.outcome}</p>
                                <h4>Acceptance</h4>
                                <p>{baseline.acceptance}</p>
                            </>
                        ) : (
                            <form onSubmit={submit('baseline')}>
                                <fieldset
                                    disabled={locked}
                                    className="v11-fields"
                                >
                                    <Dates
                                        start={project.start}
                                        end={project.due}
                                        required
                                    />
                                    <Charter
                                        currency={p.organization.currency}
                                    />
                                    <Button variant="primary" type="submit">
                                        Approve and lock baseline
                                    </Button>
                                </fieldset>
                            </form>
                        )}
                    </SharedPanel>
                    <SharedPanel className="dx-card">
                        <div className="dx-row">
                            <h2 className="dx-end">Client access</h2>
                            <StatusChip
                                label="Client access"
                                value={project.clientAccess ? 'Open' : 'Closed'}
                                disabled={locked}
                                options={['Open', 'Closed']}
                                onChange={(v) =>
                                    void saveWithUndo(
                                        'Client access updated',
                                        () => access(v === 'Open'),
                                        () => access(project.clientAccess),
                                    )
                                }
                            />
                        </div>
                        <Link
                            href={p.base + '?project=' + p.id + '&tab=client'}
                        >
                            {project.client} · Shared items
                        </Link>
                    </SharedPanel>
                </div>
            </div>
            <Templates p={p} locked={locked} />
            <SharedPanel className="dx-card">
                <h3>Danger zone · Handover and closure</h3>
                {closure ? (
                    <>
                        <strong>
                            {closure.recipient} ·{' '}
                            {date(formatter, closure.date, true)}
                        </strong>
                        <p>{closure.handover}</p>
                        <p>{closure.lessons}</p>
                    </>
                ) : (
                    <>
                        <p>
                            Meet the charter quality target, complete work and
                            milestones, resolve issues and high risks, and clear
                            pending reviews and changes before closing.
                        </p>
                        <form className="dx-review" onSubmit={submit('log')}>
                            <fieldset disabled={locked} className="dx-row">
                                <label>
                                    Quality check
                                    <input required name="title" />
                                </label>
                                <input
                                    type="hidden"
                                    name="day"
                                    value={p.today}
                                />
                                <input type="hidden" name="actual" value="0" />
                                <label>
                                    Tests run
                                    <input
                                        required
                                        type="number"
                                        name="tested"
                                        min={1}
                                    />
                                </label>
                                <label>
                                    Passed
                                    <input
                                        required
                                        type="number"
                                        name="passed"
                                        min={0}
                                    />
                                </label>
                                <Button type="submit">Record checks</Button>
                            </fieldset>
                        </form>
                        <form className="dx-review" onSubmit={submit('close')}>
                            <fieldset disabled={locked} className="v11-fields">
                                <label>
                                    Recipient
                                    <input required name="recipient" />
                                </label>
                                <label>
                                    Handover notes
                                    <textarea required name="handover" />
                                </label>
                                <label>
                                    Lessons learned
                                    <textarea required name="lessons" />
                                </label>
                                <Button className="dx-close" type="submit">
                                    Hand over and close project
                                </Button>
                            </fieldset>
                        </form>
                    </>
                )}
            </SharedPanel>
        </>
    );
}
