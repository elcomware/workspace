import { type Formatter } from '@/lib/format';
import type { DataServerState } from '@/components/design-system/DataTable';
import type { Desk } from '../delivery/desk-model';
import type { Project } from '../delivery/types';
import type { Data } from '../registers/model';
import type { GateData } from '../gates/Gates';
export type Performance = {
    budget: number;
    currency: string;
    pv: number;
    ev: number;
    ac: number;
    sv: number;
    cv: number;
    spi: number | null;
    cpi: number | null;
    eac: number | null;
    etc: number | null;
    vac: number | null;
    risk: number;
    links: { id: number; title: string; kind: string }[];
    topRisk: { id: number; title: string } | null;
    changes: number;
    entries: {
        date: string;
        source: string;
        amount: number;
        title: string;
        phaseId: number | null;
        taskId: number | null;
    }[];
    actual: Record<string, number>;
    series: {
        iso: string;
        pv: number;
        ac: number;
        ev: number;
        done: number;
        points: number;
    }[];
    phases: {
        id: number;
        name: string;
        start: string;
        end: string | null;
        decision: string | null;
        awaiting: boolean;
        items: string[];
        allocations: Record<string, number>;
    }[];
};
export type Workspace = Desk & {
    otherProjects?: {
        id: string;
        code: string;
        tasks: { id: number; title: string }[];
        links: Performance['links'];
        phases: Pick<Performance['phases'][number], 'id' | 'name' | 'items'>[];
    }[];
    processNames: Record<string, string>;
    portfolioPage?: {
        ids: string[];
        state: DataServerState;
        summary: Record<string, number>;
    } | null;
    templates: { id: number; name: string }[];
    space: number | null;
    performance: Record<string, Performance>;
    registers: Data;
    gates: GateData;
    work: unknown;
};
export type Selected = Workspace & { project: Project; metrics: Performance };
export const ratio = (formatter: Formatter, n: number | null) =>
    formatter.number(n, 2);
export const cash = (
    formatter: Formatter,
    n: number | null,
    currency: string,
) => formatter.money(n, currency);
export function health(p: Performance, late: boolean) {
    const score = (n: number | null) =>
        n === null
            ? 'Unrated'
            : n < 0.8
              ? 'Critical'
              : n < 1
                ? 'Watch'
                : 'On track';
    return {
        Schedule: late ? 'Critical' : score(p.spi),
        Cost: p.ac > p.budget && p.budget ? 'Critical' : score(p.cpi),
        Scope: p.changes ? 'Watch' : 'On track',
        Risk: p.risk >= 15 ? 'Critical' : p.risk >= 8 ? 'Watch' : 'On track',
    };
}
