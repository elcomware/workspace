import { useState } from 'react';
import { useT } from '@/lib/i18n';
import { ChevronDown, ListCollapse, ListChevronsUpDown } from 'lucide-react';

// Keep display preferences local to one demo member, separate from shared business records.
export function useBoardCards(
    board: string,
    member: string,
    rows: { id: string }[],
    initialExpanded: readonly string[] = [],
) {
    const { t } = useT();
    const key = 'ew-fold:' + member + ':' + board;
    const [expanded, setExpanded] = useState<Set<string>>(() => {
        try {
            const saved = sessionStorage.getItem(key);
            if (saved === null) return new Set(initialExpanded);
            const previous = JSON.parse(saved);
            if (Array.isArray(previous))
                return new Set(previous.filter((id) => typeof id === 'string'));
        } catch {
            /* Private browsing may disable storage. */
        }
        return new Set(initialExpanded);
    });
    function change(ids: string[], open: boolean) {
        const next = new Set(expanded);
        for (const id of ids) {
            if (open) next.add(id);
            else next.delete(id);
        }
        setExpanded(next);
        try {
            sessionStorage.setItem(key, JSON.stringify([...next]));
        } catch {
            /* Keep in-memory settings. */
        }
    }
    const all = rows.length > 0 && rows.every((row) => expanded.has(row.id));
    return {
        isOpen: (id: string) => expanded.has(id),
        toggle: (id: string, name: string) => {
            const open = expanded.has(id);
            const label = open
                ? t('Collapse :name', { name })
                : t('Expand :name', { name });
            return (
                <button
                    type="button"
                    className="bc-fold"
                    aria-label={label}
                    title={label}
                    aria-expanded={open}
                    onClick={() => change([id], !open)}
                >
                    <ChevronDown size={16} aria-hidden="true" />
                </button>
            );
        },
        switcher: (
            <button
                type="button"
                className="bc-switcher"
                aria-label={all ? t('Collapse all') : t('Expand all')}
                disabled={!rows.length}
                onClick={() =>
                    change(
                        rows.map((row) => row.id),
                        !all,
                    )
                }
            >
                {all ? (
                    <ListCollapse size={15} aria-hidden="true" />
                ) : (
                    <ListChevronsUpDown size={15} aria-hidden="true" />
                )}
                <span>{all ? t('Collapse all') : t('Expand all')}</span>
            </button>
        ),
    };
}
