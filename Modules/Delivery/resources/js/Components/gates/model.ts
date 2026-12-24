import type { Desk } from '../delivery/desk-model';
import type { Project } from '../delivery/types';
export type Item = {
    key?: string;
    status?: string;
    attachment?: string | null;
    title: string;
    criteria: string;
    format: string;
    description: string;
    owner: number;
    due: string;
    value: number | null;
    shared: boolean;
};
export type Version = {
    client_name: string | null;
    decided_by: number | null;
    decided_at: string | null;
    changes: string[];
    id: number;
    revision: number;
    decision: string | null;
    conditions: string | null;
    shared: boolean;
    approval: boolean;
    author_id: number;
    created_at: string;
    comment: string | null;
    response: string | null;
    responded_at: string | null;
    items: Item[];
    checks: number[];
    name: string;
    starts: string;
    ends: string;
    change_id: number | null;
};
export type Phase = {
    id: number;
    name: string;
    starts: string;
    ends: string | null;
    history: Version[];
};
export type GateData = {
    space: string;
    phases: Phase[];
    checks: { id: number; kind: string; title: string; status: string }[];
    changes: { id: number; details: string }[];
};
export type Props = Desk & { project: Project; gates: GateData };
import { saveWithUndo } from '@/components/design-system/Controls';

export type Edit = {
    index: number;
    mode:
        | 'phase'
        | 'checks'
        | 'decision'
        | 'deliverable'
        | 'remove'
        | 'reorder';
    item?: number;
    change?: number;
};
export const decisions = [
    'Pending',
    'Go',
    'Go with conditions',
    'Hold',
    'Stop',
];
export function baseline({ gates, project, today }: Props, index: number) {
    const phase = gates.phases[index];
    const gate = phase?.history[0];
    const starts = phase?.starts || project.start || today;
    return {
        phase_id: phase?.id ?? null,
        revision: gate?.revision ?? 0,
        position: index + 1,
        name: phase?.name ?? '',
        starts,
        ends: phase?.ends || project.due || starts,
        decision: gate?.decision ?? null,
        conditions: gate?.conditions ?? null,
        approval: gate?.approval ?? false,
        shared: gate?.shared ?? false,
        items: gate?.items ?? [],
        checks: gate?.checks ?? [],
    };
}
export function saveField(
    props: Props,
    index: number,
    label: string,
    patch: Partial<ReturnType<typeof baseline>>,
) {
    const original = baseline(props, index);
    const path = '/projects/' + props.project.id + '/gates';
    return saveWithUndo(
        label,
        () => props.send(path, { ...original, ...patch }),
        () =>
            props.send(path, { ...original, revision: original.revision + 1 }),
    );
}

export const agreement = (g?: Version) =>
    g?.response || (g?.approval ? 'Awaiting client' : 'Draft');
export const canRevise = (p?: Phase) =>
    !p?.history.some((g) => g.response === 'Approved');
export function segments(phases: Phase[]) {
    return phases.map(({ id, name, starts, ends, history: [gate] }) => ({
        id,
        name,
        starts,
        ends,
        agreed: gate?.response === 'Approved' ? gate.responded_at : null,
        state: gate?.decision || agreement(gate),
        accepted:
            gate?.items.filter((d) => d.status === 'Accepted').length ?? 0,
        total: gate?.items.length ?? 0,
    }));
}
