import { Combobox, MemberPicker } from '@/components/design-system/Controls';
import { DateField } from '@/components/design-system/DateField';
import type { Item, Props } from './model';

export function ItemFields({
    row,
    onChange,
    props,
    shared,
}: {
    row: Item;
    onChange: (value: Item) => void;
    props: Props;
    shared: boolean;
}) {
    const update = (patch: Partial<Item>) => onChange({ ...row, ...patch });
    return (
        <>
            <label className="v11-field">
                Deliverable
                <input
                    required
                    maxLength={150}
                    value={row.title}
                    onChange={(e) => update({ title: e.target.value })}
                />
            </label>
            <div className="dg-pair">
                <label className="v11-field">
                    Format
                    <input
                        required
                        value={row.format}
                        onChange={(e) => update({ format: e.target.value })}
                    />
                </label>
                <div className="v11-field">
                    <span>Owner</span>
                    <MemberPicker
                        label="Deliverable owner"
                        members={props.members}
                        required
                        value={row.owner}
                        onChange={(v) => update({ owner: Number(v) })}
                    />
                </div>
                <label className="v11-field">
                    Internal value ({props.organization.currency})
                    <input
                        type="number"
                        min="0"
                        step="any"
                        value={row.value ?? ''}
                        onChange={(e) =>
                            update({
                                value: e.target.value
                                    ? Number(e.target.value)
                                    : null,
                            })
                        }
                    />
                </label>
                <div className="v11-field">
                    <span>Due</span>
                    <DateField
                        required
                        label="Deliverable due"
                        value={row.due}
                        onChange={(due) => update({ due })}
                    />
                </div>
            </div>
            <label className="v11-field">
                Description
                <textarea
                    rows={2}
                    value={row.description ?? ''}
                    onChange={(e) => update({ description: e.target.value })}
                />
            </label>
            <label className="v11-field">
                Acceptance criteria
                <textarea
                    rows={2}
                    required
                    value={row.criteria}
                    onChange={(e) => update({ criteria: e.target.value })}
                />
            </label>
            {shared && (
                <div className="v11-field">
                    <span>Visibility</span>
                    <Combobox
                        label="Deliverable visibility"
                        options={['Internal', 'Shared with client']}
                        value={row.shared ? 'Shared with client' : 'Internal'}
                        onChange={(v) =>
                            update({ shared: v === 'Shared with client' })
                        }
                    />
                </div>
            )}
        </>
    );
}
