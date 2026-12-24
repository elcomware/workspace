import { useFormat } from '@/lib/format';
import { Button } from '@/components/design-system/Button';
import { Panel as SharedPanel } from '@/components/design-system/Panel';
import { PersonChip } from '@/components/design-system/PersonChip';

import { StatusChip } from '@/components/design-system/Controls';
import { actionIcons } from '@/components/design-system/actionIcons';
import { agreement, type Phase, type Props, type Edit } from './model';

type Info = { phase: Phase; props: Props };
const author = (props: Props, id: number) =>
    props.members.find((m) => m.id === String(id))?.name ?? 'Former member';
const done = (status: string) =>
    ['Done', 'Closed', 'Verified', 'Approved'].includes(status);

export function GateCard({
    phase,
    props,
    can,
    selected,
    open,
}: Info & {
    can: boolean;
    selected: number;
    open: (mode: Edit['mode'], item?: number) => void;
}) {
    const formatter = useFormat();
    const gate = phase.history[0];
    const item = gate?.items[selected - 1];
    const checks = props.gates.checks.filter((c) =>
        gate?.checks.includes(c.id),
    );
    const count = checks.filter((c) => done(c.status)).length;
    const approved = gate?.response === 'Approved';
    return (
        <aside className="dg-side">
            {item && (
                <SharedPanel
                    className="dx-card dg-selection"
                    aria-live="polite"
                >
                    <div className="dg-between">
                        <small>
                            Deliverable {selected} · {item.format}
                        </small>
                        {can && (
                            <button
                                aria-label={'Edit ' + item.title}
                                className="dg-icon"
                                onClick={() =>
                                    open('deliverable', selected - 1)
                                }
                            >
                                <actionIcons.edit size={15} />
                            </button>
                        )}
                    </div>
                    <h2>{item.title}</h2>
                    <small>
                        <PersonChip
                            id={item.owner}
                            name={author(props, item.owner)}
                            full
                        />{' '}
                        · Due {formatter.date(item.due)}
                    </small>
                    {item.description && <p>{item.description}</p>}
                    <div className="dg-section">
                        <h3>Acceptance criteria</h3>
                        <p>{item.criteria}</p>
                        <div className="dg-between">
                            <StatusChip value={item.status || 'Planned'} />
                            <small>
                                {item.shared && gate.shared
                                    ? 'Shared'
                                    : 'Internal'}
                            </small>
                        </div>
                    </div>
                </SharedPanel>
            )}
            <SharedPanel className="dx-card dg-gate">
                <div className="dg-between">
                    <h2>Exit gate</h2>
                    <small>{formatter.date(phase.ends)}</small>
                </div>
                <div className="dg-section">
                    <div className="dg-between">
                        <h3>Client agreement</h3>
                        <StatusChip value={agreement(gate)} />
                    </div>
                    {gate?.response ? (
                        <small>
                            {approved
                                ? 'Agreed with the client on '
                                : (gate.client_name || props.project.client) +
                                  ' · '}
                            {formatter.date(gate.responded_at)}
                            {gate.decision ? ' · ' + gate.decision : ''}
                        </small>
                    ) : gate?.approval ? (
                        <small>
                            {props.project.client} · Requested{' '}
                            {formatter.date(gate.created_at)}
                        </small>
                    ) : (
                        <small>
                            {gate?.shared
                                ? 'Shared for information'
                                : 'Internal scope'}
                        </small>
                    )}
                    {gate?.comment && <blockquote>{gate.comment}</blockquote>}
                    {can && !approved && !gate?.approval && (
                        <Button onClick={() => open('phase')}>
                            Manage agreement
                        </Button>
                    )}
                </div>
                <div className="dg-section">
                    <div className="dg-between">
                        <h3>Gate decision</h3>
                        <StatusChip value={gate?.decision || 'Pending'} />
                    </div>
                    {gate?.decision && (
                        <small>
                            {author(props, gate.decided_by ?? gate.author_id)} ·{' '}
                            {formatter.date(gate.decided_at || gate.created_at)}
                        </small>
                    )}
                    {gate?.conditions && <p>{gate.conditions}</p>}
                    {!approved && gate?.approval && !gate.decision && (
                        <small>Client approval is required to proceed.</small>
                    )}
                    {can && gate && (
                        <Button
                            variant={
                                approved && !gate?.decision
                                    ? 'primary'
                                    : 'secondary'
                            }
                            onClick={() => open('decision')}
                        >
                            <actionIcons.record size={15} />
                            {gate?.decision
                                ? 'Update decision'
                                : 'Record gate decision'}
                        </Button>
                    )}
                </div>
            </SharedPanel>
            <SharedPanel className="dx-card dg-checklist">
                <div className="dg-between">
                    <h2>Gate checklist</h2>
                    {checks.length > 0 && (
                        <small>
                            {count} of {checks.length} done
                        </small>
                    )}
                    {can && (
                        <button
                            aria-label="Edit required checks"
                            className="dg-icon"
                            onClick={() => open('checks')}
                        >
                            <actionIcons.edit size={15} />
                        </button>
                    )}
                </div>
                {checks.length ? (
                    <>
                        <progress
                            max={checks.length}
                            value={count}
                            aria-label="Completed checks"
                        />
                        {checks.map((c) => (
                            <div
                                key={c.id}
                                className="dg-check"
                                data-complete={done(c.status)}
                            >
                                <actionIcons.review size={16} />
                                <span>
                                    {c.title}
                                    <small>
                                        {c.kind} · {c.status}
                                    </small>
                                </span>
                            </div>
                        ))}
                    </>
                ) : (
                    <small>No processes or register entries required.</small>
                )}
            </SharedPanel>
        </aside>
    );
}

export function History({ phase, props }: Info) {
    const formatter = useFormat();
    return (
        <SharedPanel className="dx-card dg-history">
            <h2>Version history</h2>
            {!phase.history.length && (
                <small>No baseline recorded for this phase.</small>
            )}
            {phase.history.map((g) => (
                <article key={g.id}>
                    <div className="dg-revision">
                        <strong>version {g.revision}</strong>
                        <span>
                            {g.changes?.join(' · ') || 'Initial baseline'}
                            <small>
                                {author(props, g.author_id)} ·{' '}
                                {formatter.date(g.created_at)}
                                {g.change_id ? ' · Change #' + g.change_id : ''}
                            </small>
                        </span>
                        <span>
                            {g.response ||
                                (g.id === phase.history[0].id
                                    ? agreement(g)
                                    : 'Superseded')}
                            {g.response && (
                                <small>
                                    {g.client_name || props.project.client} ·{' '}
                                    {formatter.date(g.responded_at)}
                                </small>
                            )}
                        </span>
                    </div>
                    {g.id !== phase.history[0].id && (
                        <div className="dg-version">
                            <strong>{g.name}</strong>
                            <small>
                                {formatter.date(g.starts)} –{' '}
                                {formatter.date(g.ends)}
                            </small>
                            {g.items.map((d, i) => (
                                <p key={i}>
                                    {i + 1}. {d.title} · {d.format} ·{' '}
                                    {formatter.date(d.due)}
                                    <small>{d.criteria}</small>
                                </p>
                            ))}
                            {g.comment && <p>{g.comment}</p>}
                            {g.decision && (
                                <p>
                                    {g.decision} ·{' '}
                                    {author(props, g.decided_by ?? g.author_id)}{' '}
                                    ·{' '}
                                    {formatter.date(
                                        g.decided_at || g.created_at,
                                    )}{' '}
                                    {g.conditions}
                                </p>
                            )}
                        </div>
                    )}
                </article>
            ))}
        </SharedPanel>
    );
}
