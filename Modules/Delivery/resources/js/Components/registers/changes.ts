import { saveWithUndo } from '@/components/design-system/Controls';
import { path, type Entry, type Props } from './model';
export type Draft = Pick<
    Entry,
    'status' | 'title' | 'summary' | 'process' | 'shared' | 'data'
>;
export const statuses = ['Open', 'In progress', 'Mitigated', 'Done', 'Closed'];
export function draft(row: Entry): Draft {
    const { title, status, summary, process, shared, data } = row;
    return { title, status, summary, process, shared, data };
}
export function update(p: Props, row: Entry, patch: Partial<Draft>) {
    const before = draft(row);
    const post = (fields: Draft, revision: number) =>
        p.send(path(p), { ...fields, revision, id: row.id, kind: row.kind });
    return saveWithUndo(
        row.kind + ' updated',
        () => post({ ...before, ...patch }, row.revision),
        () => post(before, row.revision + 1),
    );
}
