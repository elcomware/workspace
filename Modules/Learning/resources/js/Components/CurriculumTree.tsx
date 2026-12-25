import {
    Tree,
    TreeRow,
    TreeToolbar,
    useTreeState,
} from '@/components/design-system/CollapsibleTree';
import { Panel } from '@/components/design-system/Panel';
import { CircleCheck, CircleDashed, Clock3, CircleAlert } from 'lucide-react';
import { useT } from '@/lib/i18n';
import { kindIcons, kindLabels, stateLabels, childKind } from './labels';
import type { Node, Selected } from './types';
import { useState, type ReactNode } from 'react';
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
    const [search, setSearch] = useState('');
    const term = search.trim().toLowerCase();
    const visible = new Set<number>();
    const indexed = new Map(rows.map((row) => [row.id, row]));
    if (term)
        for (const row of rows) {
            if (
                (row.title ?? t(kindLabels[row.kind]))
                    .toLowerCase()
                    .includes(term)
            ) {
                let node: Node | undefined = row;
                while (node) {
                    visible.add(node.id);
                    node =
                        node.parentId === null
                            ? undefined
                            : indexed.get(node.parentId);
                }
            }
        }
    const addParent =
        selected.kind === 'lesson'
            ? indexed.get(indexed.get(selected.id)?.parentId ?? 0)
            : indexed.get(selected.id);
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
        return entries
            .filter((row) => !term || visible.has(row.id))
            .flatMap((row) => {
                const Icon = kindIcons[row.kind],
                    expandable = children.has(row.id),
                    label = row.title ?? t(kindLabels[row.kind]),
                    status = t(stateLabels[row.state] ?? stateLabels.missing),
                    StatusIcon =
                        row.state === 'reviewed'
                            ? CircleCheck
                            : row.state === 'draft'
                              ? Clock3
                              : row.state === 'needs_review'
                                ? CircleAlert
                                : CircleDashed;
                return [
                    <TreeRow
                        key={row.id}
                        id={String(row.id)}
                        parentId={
                            row.parentId === null
                                ? undefined
                                : String(row.parentId)
                        }
                        depth={depth}
                        label={<span title={label}>{label}</span>}
                        name={label + ' · ' + status}
                        icon={
                            <span
                                className={
                                    'v-icon-tile is-sm tone-' +
                                    (row.kind === 'programme'
                                        ? 'violet'
                                        : row.kind === 'course'
                                          ? 'info'
                                          : row.kind === 'module'
                                            ? 'success'
                                            : 'warning')
                                }
                            >
                                <Icon size={15} />
                            </span>
                        }
                        selected={row.id === selected.id}
                        trailing={
                            <span
                                className="learning-tree-status"
                                data-state={row.state}
                                title={status}
                                aria-hidden="true"
                            >
                                {expandable && (
                                    <small>
                                        {children.get(row.id)?.length}
                                    </small>
                                )}
                                <StatusIcon size={14} />
                            </span>
                        }
                        open={
                            expandable
                                ? term
                                    ? true
                                    : tree.isOpen(String(row.id))
                                : undefined
                        }
                        onToggle={(open) => tree.setOpen(String(row.id), open)}
                        onSelect={() => choose(row.id)}
                    />,
                    ...(expandable && (term || tree.isOpen(String(row.id)))
                        ? rendered(row.id, depth + 1)
                        : []),
                ];
            });
    };
    return (
        <Panel
            className="learning-author-outline"
            title={t('Course structure')}
            actions={<TreeToolbar state={tree} />}
            footer={
                !dirty &&
                addParent &&
                childKind[addParent.kind] && (
                    <NewNode
                        key={selected.id + ':' + locale}
                        base={base}
                        parent={addParent.id}
                        kind={childKind[addParent.kind]}
                        locale={locale}
                    />
                )
            }
        >
            <input
                className="learning-outline-search"
                type="search"
                aria-label={t('Search in programme')}
                placeholder={t('Search in programme')}
                value={search}
                onChange={(e) => setSearch(e.target.value)}
            />
            <Tree label={t('Course structure')}>{rendered(null, 0)}</Tree>
            {term && visible.size === 0 && (
                <p className="learning-hint">{t('No matching items')}</p>
            )}
        </Panel>
    );
}
