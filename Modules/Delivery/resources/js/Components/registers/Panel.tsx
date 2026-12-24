import { Button } from '@/components/design-system/Button';
import { ChangeDecision } from './ChangeDecision';
import {
    Combobox,
    MemberPicker,
    StatusChip,
    InlineText,
} from '@/components/design-system/Controls';
import { draft, update, statuses, type Draft } from './changes';
import { RecordFields } from './RecordFields';
import { useState, useEffect, useRef } from 'react';
import { MediaPicker } from '@/components/design-system/MediaPicker';
import { DateField } from '@/components/design-system/DateField';
import { RecordHistory } from './RecordHistory';
import { path, states, url } from './model';
import type { Props, Entry, Data } from './model';
export function Panel({
    p,
    row,
    kind,
    item,
    close,
}: {
    p: Props;
    row?: Entry;
    kind: string;
    item?: string[];
    close: () => void;
}) {
    const d = p.registers as Data;
    const [local, edit] = useState<Draft>({
        title: item?.[4] ?? '',
        summary: '',
        status: item ? 'Not started' : 'Open',
        process: item?.[0] ?? null,
        shared: false,
        data: {},
    });
    const [exclude, setExclude] = useState(false);
    const [reason, setReason] = useState('');
    const current = row ? draft(row) : local;
    const { data, status } = current;
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [picker, pick] = useState(false);
    const change = kind === 'Change' && row;
    const linked = d.records.filter(
        (r) => item && r.kind !== 'Process' && r.process === item[0],
    );
    const send = async (body: Record<string, unknown>, endpoint = path(p)) => {
        setBusy(true);
        const result = await p.send(endpoint, body);
        if (result === true) close();
        else setError(String(result));
        setBusy(false);
    };
    const locked = !p.canManage || !!change || busy;
    const apply = async (patch: Partial<Draft>) => {
        if (locked) return;
        if (!row) {
            edit({ ...current, ...patch });
            return;
        }
        setBusy(true);
        const ok = await update(p, row, patch);
        setBusy(false);
        if (ok) setExclude(false);
    };
    const set = (key: string, value: string) =>
        void apply({ data: { ...data, [key]: value } });
    const unlinked = { value: '', label: 'Unlinked' };
    const title = kind === 'Risk' ? 'Risk event' : 'Title';
    const panel = useRef<HTMLElement>(null);
    useEffect(() => {
        if (window.innerWidth < 1100)
            panel.current?.scrollIntoView({ block: 'start' });
    }, []);
    return (
        <aside ref={panel} className="rg-panel">
            <div className="rg-bar rg-head">
                <h3>
                    {item
                        ? item[0] + ' · ' + item[4]
                        : row
                          ? kind + ' · version ' + row.revision
                          : 'New ' + kind.toLowerCase()}
                </h3>
                {!row && p.canManage && (
                    <Button
                        type="button"
                        variant="primary"
                        disabled={busy}
                        onClick={() => void send({ ...current, kind })}
                    >
                        Create
                    </Button>
                )}
                <Button onClick={close}>Close</Button>
            </div>
            {item && (
                <div className="rg-ref">
                    <b>Input</b> {item[5]}
                    <b>Technique</b> {item[6]}
                    <b>Output</b> {item[7]}
                </div>
            )}
            <div className="v11-fields">
                {!item && (
                    <>
                        <label className="rg-title">
                            {row ? null : title}
                            {row ? (
                                <InlineText
                                    label={title}
                                    value={current.title}
                                    disabled={locked}
                                    required
                                    onChange={(v) => void apply({ title: v })}
                                />
                            ) : (
                                <input
                                    required
                                    value={local.title}
                                    maxLength={230}
                                    onChange={(e) =>
                                        edit({
                                            ...local,
                                            title: e.target.value,
                                        })
                                    }
                                />
                            )}
                        </label>
                    </>
                )}
                <div className="rg-fields">
                    {' '}
                    {kind !== 'Change' && (
                        <label>
                            State
                            <StatusChip
                                value={exclude ? 'Not applicable' : status}
                                options={
                                    item
                                        ? [...states, 'Not applicable']
                                        : statuses
                                }
                                disabled={locked}
                                onChange={(v) => {
                                    if (v === 'Not applicable' && row) {
                                        setExclude(true);
                                        return;
                                    }
                                    setExclude(false);
                                    void apply({ status: v });
                                }}
                            />
                        </label>
                    )}
                    <label>
                        Owner
                        <MemberPicker
                            label="Owner"
                            members={p.members}
                            disabled={locked}
                            value={data.owner ?? ''}
                            onChange={(v) => set('owner', v)}
                        />
                    </label>
                </div>
                {!item && (
                    <>
                        <h3>Details</h3>
                        <label>
                            Summary
                            <InlineText
                                label="Summary"
                                value={current.summary ?? ''}
                                multiline
                                disabled={locked}
                                onChange={(v) => void apply({ summary: v })}
                            />
                        </label>
                        <label>
                            Visibility
                            <Combobox
                                label="Visibility"
                                value={
                                    current.shared
                                        ? 'Shared with client'
                                        : 'Internal'
                                }
                                disabled={locked}
                                options={['Internal', 'Shared with client']}
                                onChange={(v) =>
                                    void apply({ shared: v !== 'Internal' })
                                }
                            />
                        </label>
                        {current.shared && (
                            <small>
                                Clients see the title, summary and status.
                            </small>
                        )}
                        <label>
                            Process
                            <Combobox
                                label="Process"
                                value={current.process ?? ''}
                                disabled={locked}
                                onChange={(v) =>
                                    void apply({ process: v || null })
                                }
                                options={[
                                    unlinked,
                                    ...d.catalog.map((c) => ({
                                        value: c[0],
                                        label: c[0] + ' · ' + c[4],
                                    })),
                                ]}
                            />
                        </label>
                    </>
                )}
                <div className="rg-fields">
                    <label>
                        Due phase
                        <Combobox
                            label="Due phase"
                            options={[
                                unlinked,
                                ...d.phases.map((c) => ({
                                    value: c.id,
                                    label: c.name,
                                })),
                            ]}
                            value={data.phase ?? ''}
                            disabled={locked}
                            onChange={(v) => set('phase', v)}
                        />
                    </label>
                    {!item && (
                        <>
                            <label>
                                Deliverable
                                <Combobox
                                    label="Deliverable"
                                    options={[
                                        unlinked,
                                        ...d.deliverables.map((c) => ({
                                            value: c.id,
                                            label: c.title,
                                        })),
                                    ]}
                                    value={data.deliverable ?? ''}
                                    disabled={locked}
                                    onChange={(v) => set('deliverable', v)}
                                />
                            </label>
                            <label>
                                Review date
                                <DateField
                                    label="Review date"
                                    disabled={locked}
                                    value={data.review ?? ''}
                                    onChange={(v) => set('review', v)}
                                />
                            </label>
                        </>
                    )}
                </div>
                {!item && (
                    <RecordFields
                        p={p}
                        kind={kind}
                        data={data}
                        set={set}
                        locked={locked}
                    />
                )}
                {exclude && (
                    <label>
                        Reason for exclusion
                        <input
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                        />
                        <Button
                            type="button"
                            disabled={!reason.trim() || locked}
                            onClick={() =>
                                void apply({
                                    status: 'Not applicable',
                                    data: { ...data, reason },
                                })
                            }
                        >
                            Exclude process
                        </Button>
                    </label>
                )}
                {[
                    ...(item
                        ? [status === 'Not applicable' ? 'reason' : 'evidence']
                        : []),
                    'notes',
                ].map((k) => {
                    const label =
                        k === 'notes'
                            ? 'Internal notes'
                            : k === 'reason'
                              ? 'Reason for exclusion'
                              : 'Evidence';
                    return (
                        <label key={k}>
                            {label}
                            <InlineText
                                label={label}
                                value={data[k] ?? ''}
                                required={k === 'reason'}
                                multiline
                                disabled={locked}
                                onChange={(v) => set(k, v)}
                            />
                        </label>
                    );
                })}
                {data.file && (
                    <div>
                        <a href={'/media/items/' + data.file + '/download'}>
                            {data.fileTitle}
                        </a>
                        {!locked && (
                            <Button
                                type="button"
                                onClick={() => set('file', '')}
                            >
                                Remove
                            </Button>
                        )}
                    </div>
                )}
                {!locked && (
                    <Button type="button" onClick={() => pick(true)}>
                        Attach project file
                    </Button>
                )}
            </div>
            {change && (
                <ChangeDecision p={p} change={change} busy={busy} send={send} />
            )}{' '}
            {error && <p role="alert">{error}</p>}
            {item && (
                <>
                    <h4>Linked records · {linked.length}</h4>
                    {linked.map((r) => (
                        <a
                            key={r.id}
                            href={url(p, {
                                tab: 'registers',
                                kind: r.kind,
                                record: String(r.id),
                            })}
                        >
                            {r.kind} · {r.title}
                        </a>
                    ))}
                </>
            )}
            {row && <RecordHistory row={row} p={p} />}{' '}
            <MediaPicker
                modern
                open={picker}
                spaceKey={d.space}
                onClose={() => pick(false)}
                onSelect={([f]) => {
                    void apply({
                        data: {
                            ...data,
                            file: String(f.id),
                            fileTitle: f.title,
                        },
                    });
                    pick(false);
                }}
            />
        </aside>
    );
}
