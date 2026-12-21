import {
    MemberPicker,
    StatusChip,
    saveWithUndo,
} from '@/components/v11/Controls';
import { lanes, priorities } from '../delivery/desk-model';
import type { Row, ViewProps } from './model';

type Field =
    | 'title'
    | 'description'
    | 'blocked'
    | 'sprint'
    | 'points'
    | 'assignee'
    | 'status'
    | 'priority';
type Props = { p: ViewProps; t: Row };
export function changeField(p: ViewProps, t: Row, key: Field, value: string) {
    const name =
        key === 'status' ? 'lane' : key === 'assignee' ? 'assignee_id' : key;
    if (String(t[key]) === value) return;
    const send = (v: string | number) =>
        p.send('/work/' + p.project.id, { task: t.id, patch: { [name]: v } });
    void saveWithUndo(
        'Task ' + key,
        () => send(value),
        () => send(t[key]),
    );
}
export function TaskStatus({ p, t }: Props) {
    return (
        <StatusChip
            label={'Status of ' + t.title}
            options={lanes}
            value={t.status}
            onChange={
                p.edit ? (v) => changeField(p, t, 'status', v) : undefined
            }
        />
    );
}
export function TaskOwner({ p, t }: Props) {
    return (
        <MemberPicker
            label={'Owner of ' + t.title}
            members={p.members}
            value={t.assignee}
            disabled={!p.edit}
            onChange={(v) => changeField(p, t, 'assignee', v)}
        />
    );
}
export function TaskPriority({ p, t }: Props) {
    return (
        <StatusChip
            label={'Priority of ' + t.title}
            options={priorities}
            value={t.priority}
            onChange={
                p.edit ? (v) => changeField(p, t, 'priority', v) : undefined
            }
        />
    );
}
