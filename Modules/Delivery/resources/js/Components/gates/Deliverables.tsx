import { useFormat } from '@/lib/format';
import { PersonChip } from '@/components/design-system/PersonChip';
import { useLayoutEffect, useRef, useState } from 'react';
import {
    DataTable,
    type DataColumn,
} from '@/components/design-system/DataTable';
import { actionIcons } from '@/components/design-system/actionIcons';
import { InlineText, StatusChip } from '@/components/design-system/Controls';

import { cash } from '../home/model';
import {
    canRevise,
    saveField,
    type Phase,
    type Edit,
    type Props,
    type Item,
} from './model';

type Inputs = {
    props: Props;
    phase: Phase;
    index: number;
    can: boolean;
    expanded: number;
    expand: (id: number) => void;
    open: (mode: Edit['mode'], item?: number) => void;
    file: (mode: 'attach' | 'deliver', item: number) => void;
};

export function Deliverables({
    props,
    phase,
    index,
    can,
    expanded,
    expand,
    open,
    file,
}: Inputs) {
    const formatter = useFormat();
    const table = useRef<HTMLElement>(null);
    const [width, resize] = useState(0);
    useLayoutEffect(() => {
        const node = table.current!;
        const observer = new ResizeObserver(() => resize(node.clientWidth));
        resize(node.clientWidth);
        observer.observe(node);
        return () => observer.disconnect();
    }, []);
    const thresholds: Record<string, number> = {
        num: 440,
        owner: 440,
        visibility: 530,
        due: 610,
        value: 720,
        format: 840,
    };
    const gate = phase.history[0];
    const rows = (gate?.items ?? []).map((d, i) => ({
        ...d,
        id: i + 1,
        ownerName:
            props.members.find((m) => Number(m.id) === Number(d.owner))?.name ||
            'Former member',
        status: d.status || 'Planned',
        visible: gate.shared && d.shared,
    }));
    const editable = can && canRevise(phase);
    const update = (id: number, patch: Partial<Item>) =>
        saveField(props, index, 'Deliverable updated', {
            items: gate.items.map((d, i) =>
                i === id - 1 ? { ...d, ...patch } : d,
            ),
        });
    function amount(value: number | null) {
        return cash(formatter, value, props.organization.currency);
    }
    const columns: DataColumn<(typeof rows)[number]>[] = [
        {
            key: 'num',
            label: '#',
            value: (r) => r.id,
            sortable: false,
        },
        {
            key: 'item',
            label: 'Deliverable',
            value: (r) => r.title,
            render: (r) => (
                <button
                    className="dg-expand"
                    aria-expanded={expanded === r.id}
                    onClick={() => expand(expanded === r.id ? 0 : r.id)}
                >
                    <span>{r.title}</span>
                </button>
            ),
        },
        {
            key: 'format',
            label: 'Format',
            value: (r) => r.format,
            sortable: false,
        },
        {
            key: 'owner',
            label: 'Owner',
            value: (r) => r.ownerName,
            sortable: false,
            render: (r) => <PersonChip id={r.owner} name={r.ownerName} />,
        },
        {
            key: 'due',
            label: 'Due',
            value: (r) => formatter.date(r.due),
            sortable: false,
        },
        {
            key: 'value',
            label: 'Value',
            value: (r) => amount(r.value),
            align: 'right',
            sortable: false,
        },
        {
            key: 'status',
            label: 'Status',
            value: (r) => r.status,
            sortable: false,
            render: (r) =>
                editable && ['Planned', 'In progress'].includes(r.status) ? (
                    <StatusChip
                        label={'Status of ' + r.title}
                        value={r.status}
                        options={['Planned', 'In progress']}
                        onChange={(status) => update(r.id, { status })}
                    />
                ) : (
                    <StatusChip value={r.status} />
                ),
        },
        {
            key: 'visibility',
            label: 'Access',
            value: (r) => (r.visible ? 'Shared' : 'Internal'),
            sortable: false,
            render: (r) => (
                <span title={r.visible ? 'Shared with client' : 'Internal'}>
                    {r.visible ? (
                        <actionIcons.publish
                            aria-label="Shared with client"
                            size={16}
                        />
                    ) : (
                        <actionIcons.unpublish
                            aria-label="Internal"
                            size={16}
                        />
                    )}
                </span>
            ),
        },
    ];
    return (
        <section ref={table} className="dg-table">
            <DataTable
                title="Deliverables"
                id="delivery.phase.items"
                mode="scroll"
                height="none"
                rows={rows}
                empty="No deliverables planned for this phase."
                columns={columns.filter(
                    (column) => width >= (thresholds[column.key] ?? 0),
                )}
                actions={
                    can
                        ? (r) => [
                              {
                                  label: 'Edit',
                                  icon: actionIcons.edit,
                                  run: () => open('deliverable', r.id - 1),
                              },
                              {
                                  label: 'Deliver to client',
                                  icon: actionIcons.send,
                                  disabled:
                                      !r.visible || !props.project.clientAccess,
                                  run: () => file('deliver', r.id - 1),
                              },
                              {
                                  label: 'Attach file',
                                  icon: actionIcons.document,
                                  run: () => file('attach', r.id - 1),
                              },
                              {
                                  label: 'Remove',
                                  icon: actionIcons.remove,
                                  run: () => open('remove', r.id - 1),
                              },
                          ]
                        : undefined
                }
                renderDetail={(r) =>
                    expanded !== r.id ? null : (
                        <div className="dg-detail">
                            <div className="dg-meta">
                                <span>{r.ownerName}</span>
                                <span className="dg-format">{r.format}</span>
                                <span className="dg-value">
                                    {amount(r.value)}
                                </span>
                                <span className="dg-due">
                                    {formatter.date(r.due)}
                                </span>
                                <span>
                                    {r.visible
                                        ? 'Shared with client'
                                        : 'Internal'}
                                </span>
                            </div>
                            <div className="dg-pair">
                                {(['description', 'criteria'] as const).map(
                                    (k) => {
                                        const label =
                                            k === 'description'
                                                ? 'Description'
                                                : 'Acceptance criteria';
                                        return (
                                            <div key={k}>
                                                <small>{label}</small>
                                                {editable ? (
                                                    <InlineText
                                                        label={label}
                                                        value={r[k] ?? ''}
                                                        multiline
                                                        required={
                                                            k === 'criteria'
                                                        }
                                                        onChange={(value) =>
                                                            update(r.id, {
                                                                [k]: value,
                                                            })
                                                        }
                                                    />
                                                ) : (
                                                    <p>
                                                        {r[k] ||
                                                            'None provided'}
                                                    </p>
                                                )}
                                            </div>
                                        );
                                    },
                                )}
                            </div>
                            {r.attachment && (
                                <small>Private file · {r.attachment}</small>
                            )}
                        </div>
                    )
                }
            />
            {can && (
                <button className="dg-add" onClick={() => open('deliverable')}>
                    <actionIcons.add size={16} /> Deliverable
                </button>
            )}
        </section>
    );
}
