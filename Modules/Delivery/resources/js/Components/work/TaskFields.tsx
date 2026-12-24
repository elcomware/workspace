import { useT } from '@/lib/i18n';
import {
    MemberPicker,
    StatusChip,
    saveWithUndo,
} from '@/components/design-system/Controls';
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
    const { t: translate } = useT();
    return (
        <StatusChip
            label={translate('Status of :task', { task: t.title })}
            options={lanes.map((value) => ({ value, label: translate(value) }))}
            value={t.status}
            onChange={
                p.edit ? (v) => changeField(p, t, 'status', v) : undefined
            }
        />
    );
}
export function TaskOwner({ p, t }: Props) {
    const { t: translate } = useT();
    return (
        <MemberPicker
            label={translate('Owner of :task', { task: t.title })}
            placeholder={translate('Unassigned')}
            members={p.members}
            value={t.assignee}
            disabled={!p.edit}
            onChange={(v) => changeField(p, t, 'assignee', v)}
        />
    );
}
export function TaskPriority({ p, t }: Props) {
    const { t: translate } = useT();
    return (
        <StatusChip
            label={translate('Priority of :task', { task: t.title })}
            options={priorities.map((value) => ({
                value,
                label: translate(value),
            }))}
            value={t.priority}
            onChange={
                p.edit ? (v) => changeField(p, t, 'priority', v) : undefined
            }
        />
    );
}
