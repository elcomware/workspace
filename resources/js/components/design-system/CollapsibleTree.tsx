import {
    ChevronDown,
    ChevronRight,
    ChevronsDownUp,
    ChevronsUpDown,
} from 'lucide-react';
import {
    useCallback,
    useEffect,
    useMemo,
    useState,
    type CSSProperties,
    type DragEventHandler,
    type KeyboardEvent,
    type ReactNode,
} from 'react';
import { useT } from '@/lib/i18n';
import '@styles/design-system/builders-kit.css';

/** Expanded state of a tree, remembered in localStorage under `storageKey`. */
export type TreeState = {
    isOpen: (id: string) => boolean;
    setOpen: (id: string, open: boolean) => void;
    toggle: (id: string) => void;
    expandAll: () => void;
    collapseAll: () => void;
    /** Open each of these (e.g. the ancestors of the selected row). */
    reveal: (ids: string[]) => void;
    allOpen: boolean;
    noneOpen: boolean;
};

function readClosed(key: string): string[] {
    try {
        const v = JSON.parse(localStorage.getItem(key) || '[]');
        return Array.isArray(v) ? v.filter((x) => typeof x === 'string') : [];
    } catch {
        return [];
    }
}

/**
 * `expandable` lists every id that can open or close. Rows are open by
 * default; the closed ones are stored, so new items appear open. Pass a
 * different `storageKey` per menu to remember each one separately.
 */
export function useTreeState(
    storageKey: string,
    expandable: string[],
): TreeState {
    const [closed, setClosed] = useState<string[]>(() =>
        readClosed(storageKey),
    );
    const [loaded, setLoaded] = useState(storageKey);
    if (loaded !== storageKey) {
        setLoaded(storageKey);
        setClosed(readClosed(storageKey));
    }
    useEffect(() => {
        if (loaded !== storageKey) return;
        try {
            localStorage.setItem(storageKey, JSON.stringify(closed));
        } catch {
            /* storage may be unavailable */
        }
    }, [closed, storageKey, loaded]);

    const setOpen = useCallback(
        (id: string, open: boolean) =>
            setClosed((c) =>
                open
                    ? c.filter((x) => x !== id)
                    : c.includes(id)
                      ? c
                      : [...c, id],
            ),
        [],
    );
    const idsKey = expandable.join('|');
    // eslint-disable-next-line react-hooks/exhaustive-deps
    const ids = useMemo(() => expandable, [idsKey]);
    return {
        isOpen: (id) => !closed.includes(id),
        setOpen,
        toggle: (id) => setOpen(id, closed.includes(id)),
        expandAll: () => setClosed([]),
        collapseAll: () => setClosed(ids),
        reveal: (list) =>
            setClosed((c) =>
                list.some((x) => c.includes(x))
                    ? c.filter((x) => !list.includes(x))
                    : c,
            ),
        allOpen: ids.every((id) => !closed.includes(id)),
        noneOpen: ids.length > 0 && ids.every((id) => closed.includes(id)),
    };
}

/** "Expand all / Collapse all" pair for the whole tree. */
export function TreeToolbar({
    state,
    label,
}: {
    state: TreeState;
    label?: string;
}) {
    const { t } = useT();
    return (
        <div
            className="kit-seg kit-tree-tools"
            role="group"
            aria-label={t(':label view', { label: label ?? t('Menu tree') })}
        >
            <button
                type="button"
                disabled={state.allOpen}
                onClick={state.expandAll}
            >
                <ChevronsUpDown size={15} aria-hidden="true" />
                <span>{t('Expand all')}</span>
            </button>
            <button
                type="button"
                disabled={state.noneOpen}
                onClick={state.collapseAll}
            >
                <ChevronsDownUp size={15} aria-hidden="true" />
                <span>{t('Collapse all')}</span>
            </button>
        </div>
    );
}

/**
 * Container with tree semantics. Up/Down/Home/End move focus; rows handle the
 * rest (see TreeRow).
 */
export function Tree({
    label,
    children,
    className = '',
}: {
    label: string;
    children: ReactNode;
    className?: string;
}) {
    function keys(e: KeyboardEvent<HTMLDivElement>) {
        if (e.altKey || e.ctrlKey || e.metaKey) return;
        const rows = Array.from(
            e.currentTarget.querySelectorAll<HTMLElement>('[role=treeitem]'),
        );
        const at = rows.indexOf(document.activeElement as HTMLElement);
        let next = -1;
        if (e.key === 'ArrowDown') next = Math.min(rows.length - 1, at + 1);
        else if (e.key === 'ArrowUp') next = Math.max(0, at - 1);
        else if (e.key === 'Home') next = 0;
        else if (e.key === 'End') next = rows.length - 1;
        if (next < 0 || at < 0) return;
        e.preventDefault();
        rows[next]?.focus();
    }
    return (
        <div
            className={'kit-tree ' + className}
            role="tree"
            aria-label={label}
            onKeyDown={keys}
        >
            {children}
        </div>
    );
}

export type TreeRowProps = {
    id: string;
    parentId?: string;
    depth: number;
    label: ReactNode;
    /** Accessible name when `label` is not plain text. */
    name?: string;
    icon?: ReactNode;
    trailing?: ReactNode;
    selected?: boolean;
    muted?: boolean;
    disabled?: boolean;
    /** Defined for rows that can open; omit for leaves. */
    open?: boolean;
    onToggle?: (open: boolean) => void;
    onSelect: () => void;
    /** Alt+ArrowUp / Alt+ArrowDown. */
    onMove?: (direction: -1 | 1) => void;
    /** Alt+Shift+ArrowLeft (outdent) / Alt+Shift+ArrowRight (indent). */
    onIndent?: (direction: -1 | 1) => void;
    drag?: {
        draggable: boolean;
        over?: 'before' | 'after' | 'into' | null;
        onDragStart: DragEventHandler;
        onDragOver: DragEventHandler;
        onDragLeave?: DragEventHandler;
        onDrop: DragEventHandler;
        onDragEnd: DragEventHandler;
    };
    tabbable?: boolean;
};

/** One row: chevron toggle, label and the keyboard behaviour of the WAI-ARIA tree pattern. */
export function TreeRow(p: TreeRowProps) {
    const { t } = useT();
    const expandable = p.open !== undefined;
    const { over, ...dragProps } = p.drag ?? {};
    function keys(e: KeyboardEvent<HTMLDivElement>) {
        if (e.target !== e.currentTarget) return;
        const tree = e.currentTarget.closest('[role=tree]');
        const focus = (el: Element | null | undefined) =>
            (el as HTMLElement | null)?.focus();
        if (
            e.altKey &&
            e.shiftKey &&
            (e.key === 'ArrowLeft' || e.key === 'ArrowRight')
        ) {
            e.preventDefault();
            p.onIndent?.(e.key === 'ArrowRight' ? 1 : -1);
        } else if (e.altKey && (e.key === 'ArrowUp' || e.key === 'ArrowDown')) {
            e.preventDefault();
            p.onMove?.(e.key === 'ArrowDown' ? 1 : -1);
        } else if (e.altKey || e.ctrlKey || e.metaKey) {
            return;
        } else if (e.key === 'ArrowRight') {
            e.preventDefault();
            if (expandable && !p.open) p.onToggle?.(true);
            else if (expandable) {
                const rows = Array.from(
                    tree?.querySelectorAll('[role=treeitem]') ?? [],
                );
                const next = rows[rows.indexOf(e.currentTarget) + 1];
                if (next?.getAttribute('data-parent') === p.id) focus(next);
            }
        } else if (e.key === 'ArrowLeft') {
            e.preventDefault();
            if (expandable && p.open) p.onToggle?.(false);
            else if (p.parentId)
                focus(
                    tree?.querySelector(
                        `[data-id="${CSS.escape(p.parentId)}"]`,
                    ),
                );
        } else if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            if (!p.disabled) p.onSelect();
        }
    }
    return (
        <div
            role="treeitem"
            className={
                'kit-tree-row' +
                (p.selected ? ' is-selected' : '') +
                (p.muted ? ' is-muted' : '') +
                (over ? ' is-over-' + over : '')
            }
            data-id={p.id}
            data-parent={p.parentId}
            data-depth={p.depth}
            aria-level={p.depth + 1}
            aria-selected={!!p.selected}
            aria-disabled={p.disabled || undefined}
            aria-expanded={expandable ? !!p.open : undefined}
            aria-label={p.name}
            tabIndex={p.tabbable || p.selected ? 0 : -1}
            style={{ '--kit-depth': p.depth } as CSSProperties}
            onClick={p.disabled ? undefined : p.onSelect}
            onKeyDown={keys}
            {...dragProps}
        >
            {expandable ? (
                <button
                    type="button"
                    className="kit-tree-chevron"
                    tabIndex={-1}
                    aria-label={
                        p.open
                            ? t('Collapse :name', { name: p.name ?? '' })
                            : t('Expand :name', { name: p.name ?? '' })
                    }
                    onClick={(e) => {
                        e.stopPropagation();
                        p.onToggle?.(!p.open);
                    }}
                >
                    {p.open ? (
                        <ChevronDown size={15} />
                    ) : (
                        <ChevronRight size={15} />
                    )}
                </button>
            ) : (
                <span className="kit-tree-chevron is-leaf" aria-hidden="true" />
            )}
            {p.icon}
            <span className="kit-tree-label">{p.label}</span>
            {p.trailing}
        </div>
    );
}
