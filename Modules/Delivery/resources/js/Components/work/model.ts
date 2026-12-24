import type { Task, Project, Member } from '../delivery/types';
export type Row = Task & {
    fixed?: boolean;
    start: string;
    end: string;
    phase: number | null;
    minutes: number;
    done: string | null;
    forecastStart: string;
    forecastEnd: string;
    slack: number;
    links: { from: number; lag: number; type: string }[];
    baseline?: [string, string];
    checklist?: { text: string; done: boolean }[];
    files?: Record<string, { url: string; title: string }>;
    history?: { at: string; by: string; message: string }[];
};
export type Details = {
    rows: Record<string, Row>;
    calendar: { id: number; name: string; gate: string | null }[];
    page?: {
        ids: string[];
        state: import('@/components/design-system/DataTable').DataServerState;
    };
    preview?:
        | { error: string }
        | { changes: Record<string, [string, string]>; token: string };
    weekly?: number | null;
    limits: Record<number, number | null>;
    space: string;
    phases: Record<number, string>;
    sprints: Record<string, { id: number; capacity?: number; notes?: string }>;
};
export type ViewProps = {
    project: Project;
    rows: Row[];
    all: Row[];
    members: Member[];
    today: string;
    info: Details;
    edit: boolean;
    person: (id: string) => string;
    open: (id: string) => void;
    send: import('../delivery/desk-model').Desk['send'];
    post: (path: string, data: Record<string, unknown>) => Promise<boolean>;
    save: (fields: Record<string, unknown>) => Promise<boolean>;
    query: URLSearchParams;
    set: (key: string, value: string) => void;
};
export const day = (iso: string) => Date.parse(iso.slice(0, 10)) / 86400000;
export const iso = (d: number) =>
    new Date(d * 86400000).toISOString().slice(0, 10);
export const week = (d: number) => d - ((((d + 3) % 7) + 7) % 7);
export function groups(p: ViewProps) {
    const groups = new Map<string, Row[]>();
    for (const t of p.rows) {
        const key = p.query.get('group');
        const title =
            key === 'phase'
                ? p.info.phases[t.phase ?? 0] || 'No phase'
                : key === 'person'
                  ? p.person(t.assignee)
                  : key === 'sprint'
                    ? t.sprint || 'Backlog'
                    : 'Tasks';
        if (!groups.has(title)) groups.set(title, []);
        groups.get(title)?.push(t);
    }
    return [...groups];
}
