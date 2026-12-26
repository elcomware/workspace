import {
    RemoteChoicePicker,
    type Choice,
} from '@/components/design-system/RemoteChoicePicker';
export type { Choice };
type RemoteChoiceKind = 'member' | 'permission' | 'role' | 'unit' | 'team';
export function RemotePick({
    path,
    kind,
    member,
    label,
    value,
    onChange,
}: {
    path: string;
    kind: RemoteChoiceKind;
    member?: number;
    label: string;
    value: Choice | null;
    onChange: (item: Choice | null) => void;
}) {
    return (
        <RemoteChoicePicker
            path={path}
            kind={kind}
            scope={member ? { member } : undefined}
            label={label}
            value={value}
            onChange={onChange}
        />
    );
}
