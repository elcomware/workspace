import type { DataServerState } from '@/components/design-system/DataTable';
import type { Desk } from '../delivery/desk-model';
import type { Project } from '../delivery/types';
export type Props = Desk & { project: Project; registers: unknown };
export type Entry = {
    id: number;
    title: string;
    kind: string;
    summary: string | null;
    status: string;
    shared: boolean;
    revision: number;
    process: string | null;
    data: Record<string, string>;
    change_id?: number;
    history: {
        actor: string;
        revision: number;
        at: string;
        snapshot: string;
    }[];
};
export type Data = {
    awaiting: number;
    server?: DataServerState;
    totals?: Record<string, number>;
    heat?: Record<string, number>;
    high?: number;
    records: Entry[];
    space: string;
    catalog: string[][];
    templates: { name: string; id: number }[];
    phases: { id: number; name: string }[];
    deliverables: { id: number; title: string }[];
};
export const fields: Record<string, string[]> = {
    Risk: [
        'cause',
        'effect',
        'category',
        'probability',
        'impact',
        'proximity',
        'trigger',
        'strategy',
        'response',
        'task',
        'contingency',
        'fallback',
        'residual',
    ],
    Issue: ['severity', 'resolution', 'task'],
    Decision: ['alternatives', 'rationale', 'approver'],
    Change: ['scope', 'days', 'cost', 'quality'],
    Assumption: ['validation', 'consequence'],
    Constraint: ['limit', 'impact description'],
    Stakeholder: [
        'power',
        'interest',
        'current engagement',
        'desired engagement',
    ],
    Lesson: ['context', 'recommendation'],
    Quality: ['metric', 'target', 'actual', 'acceptance criteria'],
    RACI: ['responsible', 'accountable', 'consulted', 'informed'],
    Communication: ['audience', 'channel', 'frequency', 'message'],
    Procurement: ['supplier', 'terms', 'cost', 'order'],
    Report: ['next steps'],
};
export const states = ['Not started', 'In progress', 'Done', 'Verified'];
export const path = (p: Props) => '/projects/' + p.project.id + '/records';
export function url(p: Props, params: Record<string, string>) {
    return (
        p.base + '?' + new URLSearchParams({ project: p.project.id, ...params })
    );
}
export const query = () => new URLSearchParams(window.location.search);
