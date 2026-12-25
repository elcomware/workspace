import {
    Tree,
    TreeRow,
    TreeToolbar,
    useTreeState,
} from '@/components/design-system/CollapsibleTree';
import { Panel } from '@/components/design-system/Panel';
import { useT } from '@/lib/i18n';
import { kindIcons, kindLabels, stateLabels, childKind } from './labels';
import type { Node, Selected } from './types';
import type { ReactNode } from 'react';
import { NewNode } from './NewNode';

export function CurriculumTree({
    rows,
    selected,
    choose,
    base,
    locale,
    dirty,
}: {
    rows: Node[];
    selected: Selected;
    choose: (id: number) => void;
    base: string;
    locale: string;
    dirty: boolean;
}) {
    const { t } = useT();
    const children = new Map<number | null, Node[]>();
    for (const row of rows) {
        const list = children.get(row.parentId) ?? [];
        list.push(row);
        children.set(row.parentId, list);
    }
    const ids = rows
        .filter((row) => children.has(row.id))
        .map((row) => String(row.id));
    const tree = useTreeState('learning-tree-' + base + ':' + rows[0]?.id, ids);
    const rendered = (parent: number | null, depth: number): ReactNode[] => {
        const entries = children.get(parent) ?? [];
        return entries.flatMap((row) => {
            const Icon = kindIcons[row.kind],
                expandable = children.has(row.id),
                label = row.title ?? t(kindLabels[row.kind]);
            return [
                <TreeRow
                    key={row.id}
                    id={String(row.id)}
                    parentId={
                        row.parentId === null ? undefined : String(row.parentId)
                    }
                    depth={depth}
                    label={<span title={label}>{label}</span>}
                    name={label}
                    icon={
                        <span className="v-icon-tile is-sm">
                            <Icon size={15} />
                        </span>
                    }
                    selected={row.id === selected.id}
                    trailing={
                        <small>
                            {t(stateLabels[row.state] ?? stateLabels.missing)}
                        </small>
                    }
                    open={expandable ? tree.isOpen(String(row.id)) : undefined}
                    onToggle={(open) => tree.setOpen(String(row.id), open)}
                    onSelect={() => choose(row.id)}
                />,
                ...(expandable && tree.isOpen(String(row.id))
                    ? rendered(row.id, depth + 1)
                    : []),
            ];
        });
    };
    return (
        <Panel
            title={t('Course structure')}
            actions={<TreeToolbar state={tree} />}
            footer={
                !dirty &&
                childKind[selected.kind] && (
                    <NewNode
                        key={selected.id + ':' + locale}
                        base={base}
                        parent={selected.id}
                        kind={childKind[selected.kind]}
                        locale={locale}
                    />
                )
            }
        >
            <Tree label={t('Course structure')}>{rendered(null, 0)}</Tree>
        </Panel>
    );
}
