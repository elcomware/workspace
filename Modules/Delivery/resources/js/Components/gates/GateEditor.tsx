import { useState } from 'react';
import { toast } from 'sonner';
import { Editor } from '@/components/design-system/OperationsKit';
import { ItemFields } from './ItemFields';
import { Combobox, StatusChip } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import { baseline, decisions, type Edit, type Item, type Props } from './model';

export function GateEditor({
    edit,
    close,
    ...props
}: Props & { edit: Edit; close: () => void }) {
    const { index, mode, item } = edit;
    const { gates, project, me, send } = props;
    const phase = gates.phases[index];
    const [draft, setDraft] = useState(() => baseline(props, index));
    const [row, setRow] = useState<Item>(() =>
        item === undefined
            ? {
                  title: '',
                  description: '',
                  criteria: '',
                  format: '',
                  owner: Number(project.leadId || me),
                  value: null,
                  due: draft.ends,
                  shared: false,
              }
            : draft.items[item],
    );
    const change = edit.change;
    const [search, setSearch] = useState('');
    const title = {
        phase: phase ? 'Phase baseline' : 'Add phase',
        checks: 'Required checks',
        remove: 'Remove deliverable',
        reorder: 'Reorder phases',
        decision: 'Gate decision',
        deliverable:
            item === undefined ? 'Add deliverable' : 'Edit deliverable',
    }[mode];
    return (
        <Editor
            title={title}
            close={close}
            button={
                mode === 'decision'
                    ? 'Record gate decision'
                    : mode === 'remove'
                      ? 'Confirm removal'
                      : phase
                        ? 'Create v' + (draft.revision + 1)
                        : 'Add phase'
            }
            save={async () => {
                const items = [...draft.items];
                if (mode === 'deliverable') items[item ?? items.length] = row;
                if (mode === 'remove' && item !== undefined)
                    items.splice(item, 1);
                const payload =
                    mode === 'decision' && phase?.history.length
                        ? {
                              operation: 'decision',
                              phase_id: phase.id,
                              revision: draft.revision,
                              decision: draft.decision,
                              conditions: draft.conditions,
                          }
                        : {
                              ...draft,
                              items,
                              decision:
                                  mode === 'decision' ? draft.decision : null,
                              conditions:
                                  mode === 'decision' ? draft.conditions : null,
                              change_id: change || null,
                          };
                const result = await send(
                    '/projects/' + project.id + '/gates',
                    payload,
                );
                if (typeof result === 'string') throw new Error(result);
                if (result)
                    toast.success(
                        mode === 'decision'
                            ? 'Gate decision recorded'
                            : 'Phase version ' +
                                  (draft.revision + 1) +
                                  ' created',
                    );
                return result;
            }}
        >
            <div className="v11-fields dg-fields">
                {change && (
                    <small>
                        Approved change #{change} · Saving creates a new version
                        for review.
                    </small>
                )}
                {mode === 'remove' && item !== undefined && (
                    <p>
                        Remove {row.title} from the next version of {phase.name}
                        ? The previous version will remain in the history.
                    </p>
                )}
                {mode === 'reorder' && (
                    <>
                        <strong>{phase.name}</strong>
                        <Combobox
                            label="New position"
                            value={draft.position}
                            options={gates.phases.map((p, i) => ({
                                value: i + 1,
                                label: String(i + 1) + ' · ' + p.name,
                            }))}
                            onChange={(v) =>
                                setDraft({ ...draft, position: Number(v) })
                            }
                        />
                    </>
                )}
                {mode === 'phase' && (
                    <>
                        <label className="v11-field">
                            Phase name
                            <input
                                required
                                value={draft.name}
                                maxLength={96}
                                onChange={(e) =>
                                    setDraft({ ...draft, name: e.target.value })
                                }
                            />
                        </label>
                        <div className="dg-pair">
                            <div className="v11-field">
                                <span>Starts</span>
                                <DateField
                                    required
                                    label="Phase start"
                                    value={draft.starts}
                                    onChange={(starts) =>
                                        setDraft({ ...draft, starts })
                                    }
                                />
                            </div>
                            <div className="v11-field">
                                <span>Ends</span>
                                <DateField
                                    required
                                    label="Phase finish"
                                    value={draft.ends}
                                    onChange={(ends) =>
                                        setDraft({ ...draft, ends })
                                    }
                                />
                            </div>
                        </div>
                        <div className="v11-field">
                            <span>Position</span>
                            <Combobox
                                label="Position"
                                value={draft.position}
                                options={Array.from(
                                    {
                                        length:
                                            gates.phases.length +
                                            (phase ? 0 : 1),
                                    },
                                    (_, n) => String(n + 1),
                                )}
                                onChange={(v) =>
                                    setDraft({ ...draft, position: Number(v) })
                                }
                            />
                        </div>
                        <div className="v11-field">
                            <span>Client agreement</span>
                            <Combobox
                                label="Client agreement"
                                options={[
                                    'Internal',
                                    'Share for information',
                                    'Request sign-off',
                                ]}
                                value={
                                    draft.approval
                                        ? 'Request sign-off'
                                        : draft.shared
                                          ? 'Share for information'
                                          : 'Internal'
                                }
                                onChange={(v) =>
                                    setDraft({
                                        ...draft,
                                        shared: v !== 'Internal',
                                        approval: v === 'Request sign-off',
                                    })
                                }
                            />
                        </div>
                    </>
                )}
                {mode === 'checks' && (
                    <>
                        <label className="v11-field">
                            Search processes and registers
                            <input
                                type="search"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                            />
                        </label>
                        <div className="dg-checks">
                            {gates.checks
                                .filter((c) =>
                                    (c.title + ' ' + c.kind)
                                        .toLowerCase()
                                        .includes(search.toLowerCase()),
                                )
                                .map((c) => (
                                    <label key={c.id}>
                                        <input
                                            type="checkbox"
                                            checked={draft.checks.includes(
                                                c.id,
                                            )}
                                            onChange={(e) =>
                                                setDraft({
                                                    ...draft,
                                                    checks: e.target.checked
                                                        ? [
                                                              ...draft.checks,
                                                              c.id,
                                                          ]
                                                        : draft.checks.filter(
                                                              (id) =>
                                                                  id !== c.id,
                                                          ),
                                                })
                                            }
                                        />
                                        <span>
                                            {c.title}
                                            <small>
                                                {c.kind} · {c.status}
                                            </small>
                                        </span>
                                    </label>
                                ))}
                        </div>
                        <small>
                            {draft.checks.length} required before a Go decision
                        </small>
                    </>
                )}
                {mode === 'decision' && (
                    <DecisionFields
                        decision={draft.decision}
                        conditions={draft.conditions}
                        update={(decision, conditions) =>
                            setDraft({ ...draft, decision, conditions })
                        }
                    />
                )}
                {mode === 'deliverable' && (
                    <ItemFields
                        row={row}
                        onChange={setRow}
                        props={props}
                        shared={draft.shared}
                    />
                )}
            </div>
        </Editor>
    );
}

export function DecisionFields({
    decision,
    conditions,
    update,
}: {
    decision: string | null;
    conditions: string | null;
    update: (decision: string | null, conditions: string | null) => void;
}) {
    return (
        <>
            <div className="v11-field">
                <span>Exit decision</span>
                <StatusChip
                    label="Exit decision"
                    options={decisions}
                    value={decision || 'Pending'}
                    onChange={(value) =>
                        update(value === 'Pending' ? null : value, conditions)
                    }
                />
            </div>
            <label className="v11-field">
                Conditions
                <textarea
                    required={decision === 'Go with conditions'}
                    value={conditions ?? ''}
                    onChange={(e) => update(decision, e.target.value)}
                />
            </label>
        </>
    );
}
