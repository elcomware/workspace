import { useT } from '@/lib/i18n';
import { Fragment } from 'react';
import {
    Tree,
    TreeRow,
    useTreeState,
} from '@/components/design-system/CollapsibleTree';
import { packChip, packIcon } from './presentation';
import type { Pack } from './types';

export function PackTree({
    packs,
    selectedCode,
    onChoose,
}: {
    packs: Pack[];
    selectedCode: string | null;
    onChoose: (code: string) => void;
}) {
    const { t } = useT();
    const childrenOf = new Map<string | null, Pack[]>();
    for (const pack of packs) {
        const key = pack.parent_code;
        const list = childrenOf.get(key) ?? [];
        list.push(pack);
        childrenOf.set(key, list);
    }
    const expandable = packs
        .filter((pack) => (childrenOf.get(pack.code) ?? []).length > 0)
        .map((pack) => pack.code);
    const packTree = useTreeState('jurisdictions-pack-tree', expandable);
    const roots = childrenOf.get(null) ?? packs.filter((p) => !p.parent_code);

    const renderBranch = (pack: Pack, depth: number) => {
        const children = childrenOf.get(pack.code) ?? [];
        const canOpen = children.length > 0;
        const open = canOpen ? packTree.isOpen(pack.code) : undefined;
        return (
            <Fragment key={pack.code}>
                <TreeRow
                    id={pack.code}
                    depth={depth}
                    name={pack.name}
                    label={
                        <span className="jpk-pack-label">
                            <span>{pack.name}</span>
                        </span>
                    }
                    icon={
                        <span className="v-icon-tile is-sm">
                            {packIcon(pack.kind)}
                        </span>
                    }
                    trailing={packChip(t, pack)}
                    selected={selectedCode === pack.code}
                    open={open}
                    onToggle={
                        canOpen
                            ? (next) => packTree.setOpen(pack.code, next)
                            : undefined
                    }
                    onSelect={() => onChoose(pack.code)}
                />
                {canOpen &&
                    open &&
                    children.map((child) => renderBranch(child, depth + 1))}
            </Fragment>
        );
    };

    return (
        <Tree label={t('Rule packs grouped by framework, zone and country')}>
            {roots.map((pack) => renderBranch(pack, 0))}
        </Tree>
    );
}
