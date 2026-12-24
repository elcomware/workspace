import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { DataTable } from '@/components/design-system/DataTable';
import { HelpTip } from '@/components/design-system/HelpTip';
import { msg, useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { useState } from 'react';
import { CircleCheck, Pencil } from 'lucide-react';

type Reviewer = { employee_id: number; name: string };
type Source = 'recorded_manager' | 'team_lead' | 'unit_head' | 'unresolved';
type Row = {
    id: number;
    employee_id: number;
    name: string;
    unit: string;
    manager_id: number | null;
    manager_source: Source;
    manager: string;
};
export type ConfirmedRoster = {
    id: number;
    assignments: {
        employee_id: number;
        manager_id: number;
        peer_id: number;
        reason: string;
    }[];
};
type Assignment = { manager: number; peer: number; reason: string };
const sources: Record<Source, string> = {
    recorded_manager: msg('Recorded manager'),
    team_lead: msg('Team lead'),
    unit_head: msg('Unit head'),
    unresolved: msg('Unresolved'),
};

export function RosterConfirmation({
    base,
    rows,
    reviewers,
    scope,
    fingerprint,
    onSaving,
    onDirty,
    confirmed,
    onRefresh,
}: {
    base: string;
    rows: Row[];
    reviewers: Reviewer[];
    scope: {
        date: string;
        scope: string;
        subject_id?: number;
        include_descendants?: boolean;
    };
    fingerprint: string;
    onSaving: (busy: boolean) => void;
    onDirty: (dirty: boolean) => void;
    confirmed: ConfirmedRoster | null;
    onRefresh: () => void;
}) {
    const { t } = useT();
    const formatter = useFormat();
    const [drafts, setDrafts] = useState<Record<number, Assignment>>(() =>
        Object.fromEntries(
            (confirmed?.assignments ?? []).map((entry) => [
                entry.employee_id,
                {
                    manager: entry.manager_id,
                    peer: entry.peer_id,
                    reason: entry.reason,
                },
            ]),
        ),
    );
    const [editing, setEditing] = useState<number | null>(null);
    const [bulkPeer, setBulkPeer] = useState('');
    const [busy, setBusy] = useState(false);
    const [saved, setSaved] = useState<number | null>(confirmed?.id ?? null);
    const [predecessor, setPredecessor] = useState<number | null>(
        confirmed?.id ?? null,
    );
    const [error, setError] = useState('');
    const byId = new Map(
        reviewers.map((reviewer) => [reviewer.employee_id, reviewer.name]),
    );
    const assignment = (row: Row): Assignment =>
        drafts[row.id] ?? { manager: row.manager_id ?? 0, peer: 0, reason: '' };
    const changed = (row: Row, value: Assignment) => {
        onDirty(true);
        setSaved(null);
        setError('');
        setDrafts((current) => ({ ...current, [row.id]: value }));
    };
    const valid = (row: Row): boolean => {
        const value = assignment(row);
        return (
            byId.has(value.manager) &&
            byId.has(value.peer) &&
            value.manager !== row.id &&
            value.peer !== row.id &&
            value.manager !== value.peer &&
            (value.manager === row.manager_id || !!value.reason.trim())
        );
    };
    const complete = rows.filter(valid).length;
    const tooLarge = rows.length > 1000;
    const fillPeers = () => {
        const peer = Number(bulkPeer);
        if (!byId.has(peer)) return;
        const next = { ...drafts };
        let filled = false;
        for (const row of rows) {
            const current = assignment(row);
            if (!current.peer && peer !== row.id && peer !== current.manager) {
                next[row.id] = { ...current, peer };
                filled = true;
            }
        }
        if (!filled) return;
        setDrafts(next);
        onDirty(true);
        setSaved(null);
        setError('');
    };
    const save = async () => {
        if (
            busy ||
            saved ||
            tooLarge ||
            !rows.length ||
            complete !== rows.length
        )
            return;
        setBusy(true);
        onSaving(true);
        setError('');
        try {
            const cookie = document.cookie
                .split('; ')
                .find((item) => item.startsWith('XSRF-TOKEN='));
            const response = await fetch(base + '/review-roster', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice(11) ?? ''),
                },
                credentials: 'same-origin',
                cache: 'no-store',
                body: JSON.stringify({
                    ...scope,
                    fingerprint,
                    previous_id: predecessor,
                    assignments: rows.map((row) => {
                        const value = assignment(row);
                        return {
                            employee_id: row.id,
                            manager_id: value.manager,
                            peer_id: value.peer,
                            reason: value.reason,
                        };
                    }),
                }),
            });
            if (!response.ok) {
                if (response.status === 422) {
                    const body = (await response.json()) as {
                        errors?: Record<string, string[]>;
                    };
                    setError(
                        Object.values(body.errors ?? {}).flat()[0] ??
                            t('Could not confirm the roster.'),
                    );
                } else {
                    setError(t('Could not confirm the roster.'));
                }
                return;
            }
            const result = (await response.json()) as { id: number };
            setSaved(result.id);
            setPredecessor(result.id);
            onDirty(false);
            setEditing(null);
        } catch {
            setError(t('Could not confirm the roster.'));
        } finally {
            setBusy(false);
            onSaving(false);
        }
    };

    return (
        <section className="suite" data-roster-state="ready">
            <div className="suite-head">
                <div className="suite-row">
                    <strong>
                        {t(':ready of :total assignments ready', {
                            ready: formatter.number(complete),
                            total: formatter.number(rows.length),
                        })}
                    </strong>
                    <HelpTip
                        label={t('Confirm roster')}
                        ariaLabel={t('Help with :setting settings', {
                            setting: t('Confirm roster'),
                        })}
                    >
                        {t(
                            'Confirming saves a proposal, not an appraisal. Resolve every colleague and explain changed managers.',
                        )}
                    </HelpTip>
                    {rows.length > 1 && (
                        <>
                            <Combobox
                                label={t('Peer for missing assignments')}
                                placeholder={t('Peer for missing assignments')}
                                value={bulkPeer}
                                options={reviewers.map((reviewer) => ({
                                    value: reviewer.employee_id,
                                    label: reviewer.name,
                                }))}
                                onChange={setBulkPeer}
                                disabled={busy}
                            />
                            <Button
                                disabled={
                                    busy ||
                                    !bulkPeer ||
                                    rows.every(
                                        (row) => assignment(row).peer !== 0,
                                    )
                                }
                                onClick={fillPeers}
                            >
                                {t('Fill missing peers')}
                            </Button>
                        </>
                    )}
                </div>
                <Button
                    variant="primary"
                    disabled={
                        busy ||
                        !!saved ||
                        tooLarge ||
                        !rows.length ||
                        complete !== rows.length
                    }
                    onClick={() => void save()}
                >
                    {busy ? t('Saving…') : t('Confirm roster')}
                </Button>
            </div>
            {tooLarge && (
                <p role="alert" className="suite-card">
                    {t('Split this roster into smaller groups.')}
                </p>
            )}
            {saved !== null && (
                <p role="status" className="suite-card suite-row">
                    <CircleCheck size={16} aria-hidden />
                    {t('Confirmed proposal :number', { number: String(saved) })}
                </p>
            )}
            {error && (
                <div role="alert" className="suite-card suite-row">
                    {error}
                    <Button disabled={busy} onClick={onRefresh}>
                        {t('Refresh preview')}
                    </Button>
                </div>
            )}
            <DataTable
                id="performance-review-roster"
                rows={rows}
                title={t('Proposed reviewers')}
                empty={t('No colleagues in this scope')}
                columns={[
                    {
                        key: 'person',
                        label: t('Colleague'),
                        value: (row) => row.name,
                        phone: 'title',
                        render: (row) => (
                            <button
                                className="str-link suite-row"
                                aria-label={t('Edit reviewers for :name', {
                                    name: row.name,
                                })}
                                disabled={busy}
                                onClick={() =>
                                    setEditing(
                                        editing === row.id ? null : row.id,
                                    )
                                }
                            >
                                {row.name} <Pencil size={14} aria-hidden />
                            </button>
                        ),
                    },
                    {
                        key: 'unit',
                        label: t('Unit'),
                        value: (row) => row.unit,
                        filter: true,
                        phone: 'meta',
                    },
                    {
                        key: 'manager',
                        label: t('Manager'),
                        value: (row) =>
                            byId.get(assignment(row).manager) ??
                            t('Unresolved'),
                        phone: 'meta',
                    },
                    {
                        key: 'peer',
                        label: t('Peer reviewer'),
                        value: (row) =>
                            byId.get(assignment(row).peer) ?? t('Unresolved'),
                        phone: 'meta',
                    },
                    {
                        key: 'source',
                        label: t('Source'),
                        value: (row) =>
                            assignment(row).manager &&
                            assignment(row).manager !== row.manager_id
                                ? t('Manager override')
                                : t(sources[row.manager_source]),
                        phone: 'hide',
                        render: (row) => (
                            <span className="suite-pill">
                                {assignment(row).manager &&
                                assignment(row).manager !== row.manager_id
                                    ? t('Manager override')
                                    : t(sources[row.manager_source])}
                            </span>
                        ),
                    },
                ]}
                renderDetail={(row) => {
                    if (editing !== row.id) return null;
                    const value = assignment(row);
                    return (
                        <div className="suite" data-roster-editor>
                            <div className="suite-form">
                                <label>
                                    {t('Manager')}
                                    <Combobox
                                        label={t('Manager')}
                                        placeholder={t('Choose')}
                                        disabled={busy}
                                        value={value.manager || ''}
                                        options={reviewers
                                            .filter(
                                                (reviewer) =>
                                                    reviewer.employee_id !==
                                                    row.id,
                                            )
                                            .map((reviewer) => ({
                                                value: reviewer.employee_id,
                                                label: reviewer.name,
                                            }))}
                                        onChange={(next) =>
                                            changed(row, {
                                                ...value,
                                                manager: Number(next),
                                                reason: '',
                                                peer:
                                                    value.peer === Number(next)
                                                        ? 0
                                                        : value.peer,
                                            })
                                        }
                                    />
                                </label>
                                <label>
                                    {t('Peer reviewer')}
                                    <Combobox
                                        label={t('Peer reviewer')}
                                        placeholder={t('Choose')}
                                        disabled={busy}
                                        value={value.peer || ''}
                                        options={reviewers
                                            .filter(
                                                (reviewer) =>
                                                    reviewer.employee_id !==
                                                        row.id &&
                                                    reviewer.employee_id !==
                                                        value.manager,
                                            )
                                            .map((reviewer) => ({
                                                value: reviewer.employee_id,
                                                label: reviewer.name,
                                            }))}
                                        onChange={(next) =>
                                            changed(row, {
                                                ...value,
                                                peer: Number(next),
                                            })
                                        }
                                    />
                                </label>
                                {value.manager !== row.manager_id && (
                                    <label className="wide">
                                        {t('Reason for manager override')}
                                        <textarea
                                            disabled={busy}
                                            maxLength={600}
                                            value={value.reason}
                                            onChange={(event) =>
                                                changed(row, {
                                                    ...value,
                                                    reason: event.target.value,
                                                })
                                            }
                                        />
                                    </label>
                                )}
                            </div>
                            <div className="suite-row">
                                <Button
                                    disabled={busy}
                                    onClick={() => setEditing(null)}
                                >
                                    {t('Done')}
                                </Button>
                                <span className="suite-muted">
                                    {valid(row)
                                        ? t('Assignment ready')
                                        : t('Assignment needs attention')}
                                </span>
                            </div>
                        </div>
                    );
                }}
            />
        </section>
    );
}
