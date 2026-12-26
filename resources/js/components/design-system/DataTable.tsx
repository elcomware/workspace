import { useT } from '@/lib/i18n';
import './data-table-phone.css';
import { HelpTip } from './HelpTip';
import { Panel } from './Panel';
import { Button } from './Button';
import type { ComponentType, ReactNode } from 'react';
import {
    Fragment,
    useDeferredValue,
    useEffect,
    useId,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
    useSyncExternalStore,
} from 'react';
import { createPortal } from 'react-dom';
import {
    ArrowDown,
    ArrowUp,
    Check,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    ChevronsLeft,
    ChevronsRight,
    ChevronsUpDown,
    Columns3,
    Download,
    EllipsisVertical,
    Search,
    SlidersHorizontal,
    X,
} from 'lucide-react';

/* ------------------------------------------------------------------ types */

export type RowId = string | number;
export type SortState = { key: string; dir: 'asc' | 'desc' };
export type DataIcon = ComponentType<{
    size?: number;
    'aria-hidden'?: boolean | 'true' | 'false';
}>;

export type DataColumn<T> = {
    key: string;
    label: string;
    /** Plain value: used for search, sort, value filters and CSV export. */
    value: (row: T) => string | number | null;
    render?: (row: T) => ReactNode;
    /** Trusted canonical decimal values keep their sign in CSV, without permitting formulas. */
    decimalExport?: boolean;
    /** Offer a tick-box value filter for this column. */
    filter?: boolean;
    /** Display/search text for a filter option. Its canonical value is still used for selection and queries. */
    facetLabel?: (value: string) => string;
    /** Allow sorting by this heading (default true). */
    sortable?: boolean;
    /** Start hidden until the user ticks it in the column chooser. */
    hidden?: boolean;
    align?: 'left' | 'right';
    /** Phone cards: one title and up to three labeled values. Unset uses column order. */
    phone?: 'title' | 'meta' | 'hide';
};
export type DataAction = {
    label: string;
    run: () => void;
    icon?: DataIcon;
    disabled?: boolean;
    danger?: boolean;
};
export type DataBulk<T> = {
    label: string;
    run: (rows: T[]) => void;
    icon?: DataIcon;
    disabled?: boolean;
    danger?: boolean;
};
/** What the table asks the server for (server mode). */
export type DataQuery = {
    page: number;
    perPage: number;
    sort: SortState | null;
    filters: Record<string, string[]>;
    search: string;
};
/** What the server answers with (server mode). `rows` is the current page. */
export type DataServerState = {
    total: number;
    page: number;
    perPage: number;
    sort?: SortState | null;
    filters?: Record<string, string[]>;
    /** The search the server applied, e.g. restored from the page URL. */
    search?: string;
    /** Value choices for filter columns across the whole result set. */
    facets?: Record<string, (string | { value: string; count: number })[]>;
    loading?: boolean;
};
export type DataProps<T extends { id: RowId }> = {
    rows: readonly T[];
    columns: DataColumn<T>[];
    actions?: (row: T) => DataAction[];
    /** Optional content directly below a row. Returning null keeps it collapsed. */
    renderDetail?: (row: T) => ReactNode;
    /** Toolbar actions for the ticked rows. Presence makes rows selectable. */
    bulk?: DataBulk<T>[];
    selectable?: boolean;
    title?: string;
    heading?: ReactNode;
    /** Mount table tools beside the section switcher when the table is inside a split pane. */
    toolbarHost?: HTMLElement | null;
    /** Show the same facet controls directly in the desktop toolbar; phones retain Filters. */
    inlineFilters?: boolean;
    /** Extra controls beside the title (kept for older callers). */
    tools?: ReactNode;
    /** Page-level build actions, e.g. a "New record" button, in the toolbar. */
    buildActions?: ReactNode;
    help?: string;
    empty?: string;
    /** Stable id used to remember the column choice in localStorage. */
    id?: string;
    pageSize?: number;
    pageSizes?: number[];
    /** Optional hard cap for this server table's editable page size. */
    maxPageSize?: number;
    /** Keep CSV explicitly limited to the visible page. */
    exportCurrentPage?: boolean;
    /** Hide the export control when the resource has no export capability. */
    allowExport?: boolean;
    /** Record shown in a separate, controlled inspector. */
    activeRowId?: RowId;
    /** 'page' (default) paginates; 'scroll' lazy-renders inside a scroller. */
    mode?: 'page' | 'scroll';
    /** Max height of the scroller in scroll mode. */
    height?: string;
    serverState?: DataServerState;
    onQueryChange?: (query: DataQuery) => void;
};

/* ---------------------------------------------------------------- helpers */

const collator = new Intl.Collator('en', {
    numeric: true,
    sensitivity: 'base',
});
const PRESETS = [5, 10, 20, 25, 50, 100, 250, 500];
const MAX_PER_PAGE = 500;
const text = (v: unknown): string =>
    v === null || v === undefined
        ? ''
        : typeof v === 'object'
          ? JSON.stringify(v)
          : String(v as string | number | boolean | bigint | symbol);
const norm = (v: unknown) =>
    text(v)
        .normalize('NFKD')
        .replace(/\p{Diacritic}/gu, '')
        .toLocaleLowerCase();
const clampPer = (n: number, fallback: number) =>
    Number.isFinite(n) && n >= 1
        ? Math.min(MAX_PER_PAGE, Math.floor(n))
        : fallback;

function exportRows<T>(rows: T[], columns: DataColumn<T>[], title: string) {
    const escape = (value: unknown, decimal = false) => {
        const raw = text(value);
        const safe =
            typeof value === 'string' &&
            !(decimal && /^-?[0-9]+(?:\.[0-9]+)?$/.test(raw)) &&
            // Spreadsheet formula guard: leading control characters count too.
            // eslint-disable-next-line no-control-regex
            /^[\s\u0000-\u001f]*[=+@-]/.test(raw)
                ? "'" + raw
                : raw;
        return '"' + safe.replaceAll('"', '""') + '"';
    };
    const csv = [
        columns.map((c) => escape(c.label)).join(','),
        ...rows.map((row) =>
            columns.map((c) => escape(c.value(row), c.decimalExport)).join(','),
        ),
    ].join('\r\n');
    const a = document.createElement('a');
    a.href = URL.createObjectURL(
        new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8' }),
    );
    a.download = title.replace(/[^\w-]+/g, '-') + '.csv';
    a.click();
    window.setTimeout(() => URL.revokeObjectURL(a.href), 8000);
}

/** 1 2 … 9 10: first, last, a window around the current page, gaps as "…". */
export function pageItems(page: number, pages: number): (number | 'gap')[] {
    const keep = new Set<number>([1, pages, page - 1, page, page + 1]);
    if (page <= 3) [2, 3, 4].forEach((n) => keep.add(n));
    if (page >= pages - 2)
        [pages - 1, pages - 2, pages - 3].forEach((n) => keep.add(n));
    const sorted = [...keep]
        .filter((n) => n >= 1 && n <= pages)
        .sort((a, b) => a - b);
    const out: (number | 'gap')[] = [];
    sorted.forEach((n, i) => {
        const prev = sorted[i - 1];
        if (prev !== undefined && n - prev === 2) out.push(n - 1);
        else if (prev !== undefined && n - prev > 2) out.push('gap');
        out.push(n);
    });
    return out;
}

const phoneQuery =
    typeof window === 'undefined'
        ? undefined
        : window.matchMedia('(max-width: 768px)');
const subscribePhone = (notify: () => void) => {
    phoneQuery?.addEventListener('change', notify);
    return () => phoneQuery?.removeEventListener('change', notify);
};
const isPhone = () => phoneQuery?.matches ?? false;
const desktopSnapshot = () => false;

const storageKey = (id: string) => 'ew-table:columns:' + id;
function loadHidden(id: string): string[] | null {
    try {
        const raw = window.localStorage.getItem(storageKey(id));
        const parsed: unknown = raw ? JSON.parse(raw) : null;
        return Array.isArray(parsed) ? parsed.map(String) : null;
    } catch {
        return null;
    }
}

/* ---------------------------------------------------------------- popover */

/** A small anchored panel (filters, column chooser). Esc closes, focus returns. */
function Popover({
    label,
    trigger,
    children,
    active,
    buttonLabel,
}: {
    label: string;
    trigger: ReactNode;
    children: ReactNode;
    active?: boolean;
    buttonLabel?: string;
}) {
    const [open, setOpen] = useState(false);
    const root = useRef<HTMLDivElement>(null);
    const button = useRef<HTMLButtonElement>(null);
    const panel = useRef<HTMLDivElement>(null);
    const id = useId();
    useLayoutEffect(() => {
        const node = panel.current;
        if (!open || !node) return;
        const rect = node.getBoundingClientRect();
        if (rect.right > window.innerWidth - 8) {
            node.style.insetInlineStart = 'auto';
            node.style.insetInlineEnd = '0';
        }
        node.querySelector<HTMLElement>(
            'input[type="search"], input, button',
        )?.focus({
            preventScroll: true,
        });
    }, [open]);
    useEffect(() => {
        if (!open) return;
        const away = (e: PointerEvent) => {
            if (!root.current?.contains(e.target as Node)) setOpen(false);
        };
        document.addEventListener('pointerdown', away);
        return () => document.removeEventListener('pointerdown', away);
    }, [open]);
    return (
        <div
            className="et-pop"
            ref={root}
            onKeyDown={(e) => {
                if (e.key === 'Escape' && open) {
                    e.stopPropagation();
                    setOpen(false);
                    button.current?.focus();
                }
            }}
        >
            <button
                type="button"
                ref={button}
                aria-expanded={open}
                aria-haspopup="dialog"
                aria-label={buttonLabel}
                aria-controls={open ? id : undefined}
                data-active={active || undefined}
                onClick={() => setOpen(!open)}
            >
                {trigger}
            </button>
            {open && (
                <div
                    className="et-popover"
                    id={id}
                    ref={panel}
                    role="dialog"
                    aria-label={label}
                >
                    {children}
                </div>
            )}
        </div>
    );
}

function FacetFilter({
    label,
    options,
    facetLabel,
    selected,
    onChange,
    inline = false,
}: {
    label: string;
    options: { value: string; count?: number }[];
    inline?: boolean;
    facetLabel?: (value: string) => string;
    selected: string[];
    onChange: (values: string[]) => void;
}) {
    const { t } = useT();
    const [find, setFind] = useState('');
    const needle = norm(find);
    const labeled = options.map((option) => ({
        ...option,
        label: facetLabel?.(option.value) ?? option.value,
    }));
    const shown = needle
        ? labeled.filter(
              (option) =>
                  norm(option.label).includes(needle) ||
                  norm(option.value).includes(needle),
          )
        : labeled;
    const chosen = new Set(selected);
    return (
        <Popover
            label={t('Filter: :label', { label })}
            active={selected.length > 0}
            trigger={
                <>
                    {label}
                    {selected.length > 0 && (
                        <span className="et-badge">{selected.length}</span>
                    )}
                    {inline && <ChevronDown size={14} aria-hidden />}
                </>
            }
        >
            <input
                type="search"
                aria-label={t('Search values: :label', { label })}
                placeholder={t('Search: :label', { label })}
                value={find}
                onChange={(e) => setFind(e.target.value)}
            />
            <div className="et-popover-bar">
                <button
                    type="button"
                    onClick={() =>
                        onChange([
                            ...new Set([
                                ...selected,
                                ...shown.map((o) => o.value),
                            ]),
                        ])
                    }
                >
                    {t('Select all')}
                </button>
                <button
                    type="button"
                    onClick={() => {
                        const drop = new Set(shown.map((o) => o.value));
                        onChange(selected.filter((v) => !drop.has(v)));
                    }}
                >
                    {t('None')}
                </button>
            </div>
            <ul
                className="et-facets"
                aria-label={t('Values: :label', { label })}
            >
                {shown.map((o) => (
                    <li key={o.value}>
                        <label>
                            <input
                                type="checkbox"
                                checked={chosen.has(o.value)}
                                onChange={(e) =>
                                    onChange(
                                        e.target.checked
                                            ? [...selected, o.value]
                                            : selected.filter(
                                                  (v) => v !== o.value,
                                              ),
                                    )
                                }
                            />
                            <span>{o.label}</span>
                            {o.count !== undefined && <small>{o.count}</small>}
                        </label>
                    </li>
                ))}
                {!shown.length && (
                    <li className="et-facet-empty">{t('No values')}</li>
                )}
            </ul>
        </Popover>
    );
}

/* -------------------------------------------------------------- row menu */

export function RowMenu({
    anchor,
    actions,
    close,
    label,
}: {
    anchor: HTMLButtonElement;
    actions: DataAction[];
    close: () => void;
    label: string;
}) {
    const { t } = useT();
    const dialog = useRef<HTMLDialogElement>(null);
    useLayoutEffect(() => {
        const node = dialog.current!;
        node.showModal();
        const position = () => {
            const trigger = anchor.getBoundingClientRect();
            const x = Math.max(
                10,
                Math.min(
                    window.innerWidth - node.offsetWidth - 10,
                    trigger.right - node.offsetWidth,
                ),
            );
            const below = trigger.bottom + 6;
            const y =
                below + node.offsetHeight < window.innerHeight - 8
                    ? below
                    : Math.max(10, trigger.top - node.offsetHeight - 6);
            node.style.left = x + 'px';
            node.style.top = y + 'px';
        };
        position();
        window.addEventListener('resize', position);
        node.querySelector<HTMLButtonElement>(
            '[role="menuitem"]:not(:disabled)',
        )?.focus({ preventScroll: true });
        return () => {
            window.removeEventListener('resize', position);
            node.close();
            if (anchor.isConnected) anchor.focus({ preventScroll: true });
        };
    }, [anchor]);
    return createPortal(
        <dialog
            ref={dialog}
            className="ew-menu"
            aria-label={t('Actions for :name', { name: label })}
            onCancel={close}
            onClick={(e) => {
                if (e.target === e.currentTarget) close();
            }}
            onKeyDown={(e) => {
                if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(e.key))
                    return;
                e.preventDefault();
                const items = Array.from(
                    e.currentTarget.querySelectorAll<HTMLButtonElement>(
                        '[role="menuitem"]:not(:disabled)',
                    ),
                );
                if (!items.length) return;
                const index = items.indexOf(
                    document.activeElement as HTMLButtonElement,
                );
                const i =
                    e.key === 'End'
                        ? items.length - 1
                        : e.key === 'Home'
                          ? 0
                          : (index +
                                (e.key === 'ArrowDown' ? 1 : -1) +
                                items.length) %
                            items.length;
                items[i]?.focus();
            }}
        >
            <div>
                <header>
                    <strong>{label}</strong>
                    <button
                        type="button"
                        aria-label={t('Close actions')}
                        onClick={close}
                    >
                        <X size={15} />
                    </button>
                </header>
                <div
                    role="menu"
                    aria-label={t('Actions for :name', { name: label })}
                >
                    {actions.map((a, i) => {
                        const Icon = a.icon;
                        return (
                            <button
                                type="button"
                                role="menuitem"
                                disabled={a.disabled}
                                className={a.danger ? 'danger' : ''}
                                key={i}
                                onClick={() => {
                                    close();
                                    a.run();
                                }}
                            >
                                {Icon && <Icon size={16} aria-hidden />}
                                {a.label}
                            </button>
                        );
                    })}
                </div>
            </div>
        </dialog>,
        document.body,
    );
}

/* ----------------------------------------------------------------- table */

type Entry<T> = { row: T; cells: (string | number | null)[]; hay: string };

function TableToolbar({
    host,
    children,
}: {
    host?: HTMLElement | null;
    children: ReactNode;
}) {
    const toolbar = <div className="et-tools">{children}</div>;
    return host ? createPortal(toolbar, host) : toolbar;
}

export function DataTable<T extends { id: RowId }>({
    rows,
    columns,
    title: givenTitle,
    heading,
    toolbarHost,
    inlineFilters = false,
    tools,
    buildActions,
    help,
    empty,
    bulk = [],
    selectable,
    actions,
    renderDetail,
    id,
    pageSize = 10,
    pageSizes,
    maxPageSize = MAX_PER_PAGE,
    exportCurrentPage = false,
    allowExport = true,
    activeRowId,
    mode = 'page',
    height = '28rem',
    serverState,
    onQueryChange,
}: DataProps<T>) {
    const { t } = useT();
    const identity = useId();
    const phone = useSyncExternalStore(
        subscribePhone,
        isPhone,
        desktopSnapshot,
    );
    const tableId = id ?? givenTitle ?? 'Records';
    const title = givenTitle ?? t('Records');
    const server = !!serverState;
    const scrolling = mode === 'scroll';

    /* query state: local for client mode, mirrored to the server otherwise */
    const [local, setLocal] = useState<DataQuery>({
        page: 1,
        perPage: Math.min(maxPageSize, clampPer(pageSize, 10)),
        sort: null,
        filters: {},
        search: serverState?.search ?? '',
    });
    const q: DataQuery = server
        ? {
              ...local,
              page: serverState.page,
              perPage: serverState.perPage,
              sort:
                  serverState.sort === undefined
                      ? local.sort
                      : serverState.sort,
              filters: serverState.filters ?? local.filters,
          }
        : local;
    const [expanded, expand] = useState(false);
    const [searchText, setSearchText] = useState(serverState?.search ?? '');
    const deferredSearch = useDeferredValue(searchText);
    const [checked, tick] = useState<Map<RowId, T>>(new Map());
    const [menu, setMenu] = useState<{
        id: RowId;
        anchor: HTMLButtonElement;
    } | null>(null);
    useEffect(() => setMenu(null), [phone]);
    const [hidden, setHidden] = useState<string[]>(() =>
        columns.filter((c) => c.hidden).map((c) => c.key),
    );
    const [limit, setLimit] = useState(pageSize);
    const [perDraft, setPerDraft] = useState<string | null>(null);

    useEffect(() => {
        const saved = loadHidden(tableId);
        if (saved) setHidden(saved);
    }, [tableId]);
    const chooseHidden = (next: string[]) => {
        setHidden(next);
        try {
            window.localStorage.setItem(
                storageKey(tableId),
                JSON.stringify(next),
            );
        } catch {
            /* storage unavailable: the choice just won't persist */
        }
    };
    const shown = useMemo(
        () => columns.filter((c) => !hidden.includes(c.key)),
        [columns, hidden],
    );

    const phoneColumns = shown.filter((c) => c.phone !== 'hide');
    const phoneTitle =
        phoneColumns.find((c) => c.phone === 'title') ?? phoneColumns[0];
    const phoneMeta = [
        ...phoneColumns.filter((c) => c !== phoneTitle && c.phone === 'meta'),
        ...phoneColumns.filter(
            (c) => c !== phoneTitle && c.phone === undefined,
        ),
    ].slice(0, 3);
    const sortable = shown.filter((c) => c.sortable !== false);
    const sortColumn = columns.find((c) => c.key === q.sort?.key);

    const alignment = new Map(
        shown.map((c, i) => [
            c.key,
            i === 0
                ? 'left'
                : (c.align ??
                  (rows[0] && typeof c.value(rows[0]) === 'number'
                      ? 'right'
                      : 'left')),
        ]),
    );
    const update = (patch: Partial<DataQuery>) => {
        const next = { ...q, ...patch };
        setLocal(next);
        if (server) onQueryChange?.(next);
    };

    /* server mode debounces the search box; client mode defers it */
    const search = server ? local.search : deferredSearch;
    useEffect(() => {
        if (!server) return;
        const t = window.setTimeout(() => {
            if (searchText !== local.search)
                update({ search: searchText, page: 1 });
        }, 300);
        return () => window.clearTimeout(t);
    }, [searchText]); // eslint-disable-line react-hooks/exhaustive-deps

    /* derivations: each one reruns only when its own inputs change */
    const entries = useMemo<Entry<T>[]>(
        () =>
            server
                ? []
                : rows.map((row) => {
                      const cells = columns.map((c) => c.value(row));
                      return { row, cells, hay: cells.map(norm).join(' ') };
                  }),
        [rows, columns, server],
    );
    const facets = useMemo(() => {
        const out: Record<string, { value: string; count?: number }[]> = {};
        columns.forEach((c, ci) => {
            if (!c.filter) return;
            const given = serverState?.facets?.[c.key];
            if (given) {
                out[c.key] = given.map((o) =>
                    typeof o === 'string' ? { value: o } : o,
                );
                return;
            }
            const counts = new Map<string, number>();
            const source = server
                ? rows.map((r) => String(c.value(r) ?? ''))
                : entries.map((e) => String(e.cells[ci] ?? ''));
            for (const v of source)
                if (v) counts.set(v, (counts.get(v) ?? 0) + 1);
            out[c.key] = [...counts]
                .sort((a, b) => collator.compare(a[0], b[0]))
                .map(([value, count]) => ({ value, count }));
        });
        return out;
    }, [columns, entries, rows, server, serverState?.facets]);
    const terms = useMemo(
        () => norm(search).split(/\s+/).filter(Boolean),
        [search],
    );
    const filtered = useMemo(() => {
        if (server) return rows as T[];
        const active = columns
            .map((c, i) => ({ i, set: new Set(q.filters[c.key] ?? []) }))
            .filter((f) => f.set.size);
        return entries
            .filter(
                (e) =>
                    active.every((f) => f.set.has(String(e.cells[f.i]))) &&
                    terms.every((t) => e.hay.includes(t)),
            )
            .map((e) => e.row);
    }, [server, rows, columns, entries, q.filters, terms]);
    const sorted = useMemo(() => {
        if (server || !q.sort) return filtered;
        const ci = columns.findIndex((c) => c.key === q.sort?.key);
        if (ci < 0) return filtered;
        const dir = q.sort.dir === 'asc' ? 1 : -1;
        const byRow = new Map(entries.map((e) => [e.row, e.cells[ci]]));
        return [...filtered].sort((a, b) => {
            const l = byRow.get(a) ?? null;
            const r = byRow.get(b) ?? null;
            if (l === null || r === null)
                return l === r ? 0 : l === null ? 1 : -1;
            return (
                dir *
                (typeof l === 'number' && typeof r === 'number'
                    ? l - r
                    : collator.compare(String(l), String(r)))
            );
        });
    }, [server, filtered, q.sort, columns, entries]);

    const total = server ? serverState.total : sorted.length;
    const pages = scrolling ? 1 : Math.max(1, Math.ceil(total / q.perPage));
    const page = Math.min(pages, Math.max(1, q.page));
    const offset = scrolling ? 0 : (page - 1) * q.perPage;
    const visible = useMemo(
        () =>
            server
                ? sorted
                : scrolling
                  ? sorted.slice(0, limit)
                  : sorted.slice(offset, offset + q.perPage),
        [server, sorted, scrolling, limit, offset, q.perPage],
    );
    const filterCount = Object.values(q.filters).filter((v) => v.length).length;
    const filterable = columns.filter((c) => c.filter);

    /* selection */
    const selection = selectable ?? bulk.length > 0;
    const chosen = server
        ? [...checked.values()]
        : sorted.filter((r) => checked.has(r.id));
    const some = visible.some((r) => checked.has(r.id));
    const all = some && visible.every((r) => checked.has(r.id));
    const pick = (list: readonly T[], on: boolean) => {
        const next = new Map(checked);
        for (const row of list)
            if (on) next.set(row.id, row);
            else next.delete(row.id);
        tick(next);
    };
    const name = (row: T) => String(columns[0]?.value(row) ?? row.id);
    const selected = menu ? visible.find((x) => x.id === menu.id) : undefined;
    const available = selected && actions ? actions(selected) : [];

    /* scroll mode: render more rows when the sentinel nears the viewport */
    const scroller = useRef<HTMLDivElement>(null);
    const sentinel = useRef<HTMLDivElement>(null);
    const more = scrolling && !server && limit < sorted.length;
    useEffect(() => {
        const node = sentinel.current;
        if (!more || !node) return;
        const io = new IntersectionObserver(
            (hits) => {
                if (hits.some((h) => h.isIntersecting))
                    setLimit((n) => n + Math.max(10, pageSize));
            },
            { root: scroller.current, rootMargin: '0px 0px 160px 0px' },
        );
        io.observe(node);
        return () => io.disconnect();
    }, [more, limit, pageSize]);

    function go(n: number) {
        update({ page: Math.max(1, Math.min(pages, Math.floor(n) || 1)) });
    }
    function narrowed(patch: Partial<DataQuery>) {
        setLimit(pageSize);
        tick(new Map());
        setMenu(null);
        update({ page: 1, ...patch });
    }
    function sortBy(key: string) {
        const active = q.sort?.key === key ? q.sort : null;
        narrowed({
            sort: !active
                ? { key, dir: 'asc' }
                : active.dir === 'asc'
                  ? { key, dir: 'desc' }
                  : null,
        });
    }
    function clear() {
        setSearchText('');
        narrowed({ filters: {}, search: '' });
    }
    function commitPer(raw: string) {
        setPerDraft(null);
        const n = Math.min(maxPageSize, clampPer(Number(raw), q.perPage));
        if (n !== q.perPage) update({ perPage: n, page: 1 });
    }
    const sizes = [...new Set([...(pageSizes ?? PRESETS), pageSize, q.perPage])]
        .filter((size) => size <= maxPageSize)
        .sort((a, b) => a - b);
    const first = total ? offset + 1 : 0;
    const last = offset + visible.length;
    const inlineFacets = inlineFilters && !phone;
    const filterControls = filterable.map((col) => (
        <FacetFilter
            key={col.key}
            label={col.label}
            options={facets[col.key] ?? []}
            facetLabel={col.facetLabel}
            selected={q.filters[col.key] ?? []}
            inline={inlineFacets}
            onChange={(values) =>
                narrowed({ filters: { ...q.filters, [col.key]: values } })
            }
        />
    ));

    return (
        <section
            className="ew-table"
            aria-label={title}
            aria-busy={serverState?.loading || undefined}
        >
            <TableToolbar host={toolbarHost}>
                <div className="et-heading">
                    {heading ?? <strong>{title}</strong>}
                    <span aria-live="polite">
                        {total}
                        {!server && total !== rows.length
                            ? ' / ' + rows.length
                            : ''}
                    </span>
                    {help && <HelpTip label={title}>{help}</HelpTip>}
                    {tools}
                </div>
                <div className="et-search">
                    <Search size={16} />
                    <input
                        type="search"
                        aria-label={t('Search: :label', { label: title })}
                        placeholder={
                            toolbarHost || phone
                                ? t('Search')
                                : t('Search records')
                        }
                        value={searchText}
                        onChange={(e) => {
                            setSearchText(e.target.value);
                            if (!server) narrowed({});
                        }}
                    />
                    {searchText && !filterCount && (
                        <button
                            type="button"
                            aria-label={t('Clear search')}
                            onClick={clear}
                        >
                            <X size={15} />
                        </button>
                    )}
                </div>
                {inlineFacets && filterable.length > 0 && (
                    <div className="et-inline-facets">{filterControls}</div>
                )}
                {!inlineFacets && filterable.length > 0 && (
                    <button
                        type="button"
                        aria-expanded={expanded}
                        aria-label={t('Filters')}
                        aria-controls={identity}
                        onClick={() => expand(!expanded)}
                    >
                        <SlidersHorizontal size={15} />
                        <span className="et-filter-label">{t('Filters')}</span>
                        {filterCount > 0 && (
                            <span className="et-badge">{filterCount}</span>
                        )}
                    </button>
                )}
                {filterCount > 0 && (inlineFacets || !expanded) && (
                    <button
                        type="button"
                        aria-label={t('Clear filters')}
                        onClick={clear}
                    >
                        <X size={15} />
                    </button>
                )}
                {sortable.length > 0 && (
                    <div className="et-phone-sort">
                        <Popover
                            label={t('Sort: :label', { label: title })}
                            active={!!q.sort}
                            trigger={
                                <>
                                    <ChevronsUpDown size={16} /> {t('Sort')}
                                </>
                            }
                        >
                            <strong>{t('Sort')}</strong>
                            <span className="et-sort-status" aria-live="polite">
                                {q.sort && sortColumn
                                    ? q.sort.dir === 'asc'
                                        ? t(':label · ascending', {
                                              label: sortColumn.label,
                                          })
                                        : t(':label · descending', {
                                              label: sortColumn.label,
                                          })
                                    : t('Original order')}
                            </span>
                            {sortable.map((c) => {
                                const active =
                                    q.sort?.key === c.key ? q.sort : null;
                                const Icon = !active
                                    ? ChevronsUpDown
                                    : active.dir === 'asc'
                                      ? ArrowUp
                                      : ArrowDown;
                                return (
                                    <Button
                                        key={c.key}
                                        variant="ghost"
                                        aria-pressed={!!active}
                                        aria-label={
                                            active?.dir === 'asc'
                                                ? t(':label: sort descending', {
                                                      label: c.label,
                                                  })
                                                : active?.dir === 'desc'
                                                  ? t(':label: clear sorting', {
                                                        label: c.label,
                                                    })
                                                  : t(
                                                        ':label: sort ascending',
                                                        { label: c.label },
                                                    )
                                        }
                                        onClick={() => sortBy(c.key)}
                                    >
                                        {c.label}
                                        <Icon size={15} aria-hidden />
                                    </Button>
                                );
                            })}
                        </Popover>
                    </div>
                )}
                {columns.length > 1 && (
                    <Popover
                        label={t('Choose columns')}
                        buttonLabel={t('Choose columns')}
                        active={hidden.length > 0}
                        trigger={
                            <>
                                <Columns3 size={16} />
                                <span className="et-export-label">
                                    {t('Columns')}
                                </span>
                            </>
                        }
                    >
                        <div className="et-popover-bar">
                            <strong>{t('Columns')}</strong>
                            <button
                                type="button"
                                disabled={!hidden.length}
                                onClick={() => chooseHidden([])}
                            >
                                {t('Show all')}
                            </button>
                        </div>
                        <ul className="et-facets" aria-label={t('Columns')}>
                            {columns.map((c) => {
                                const on = !hidden.includes(c.key);
                                return (
                                    <li key={c.key}>
                                        <label>
                                            <input
                                                type="checkbox"
                                                checked={on}
                                                disabled={
                                                    on && shown.length === 1
                                                }
                                                onChange={() =>
                                                    chooseHidden(
                                                        on
                                                            ? [...hidden, c.key]
                                                            : hidden.filter(
                                                                  (k) =>
                                                                      k !==
                                                                      c.key,
                                                              ),
                                                    )
                                                }
                                            />
                                            <span>{c.label}</span>
                                        </label>
                                    </li>
                                );
                            })}
                        </ul>
                    </Popover>
                )}
                {allowExport && (
                    <button
                        type="button"
                        aria-label={
                            exportCurrentPage
                                ? t('Export current page as CSV')
                                : t('Export :title as CSV', { title })
                        }
                        title={
                            exportCurrentPage
                                ? t('Export current page as CSV')
                                : t('Export selection or filtered records')
                        }
                        disabled={
                            exportCurrentPage ? visible.length === 0 : !total
                        }
                        onClick={() =>
                            exportRows(
                                exportCurrentPage
                                    ? visible
                                    : chosen.length
                                      ? chosen
                                      : sorted.length
                                        ? sorted
                                        : visible,
                                shown,
                                exportCurrentPage
                                    ? title + ' - ' + t('Current page')
                                    : title,
                            )
                        }
                    >
                        <Download size={16} />
                        <span className="et-export-label">
                            {exportCurrentPage ? t('Page CSV') : 'CSV'}
                        </span>
                    </button>
                )}
                {buildActions && <div className="et-build">{buildActions}</div>}
            </TableToolbar>
            {expanded && !inlineFacets && (
                <div className="et-filters" id={identity}>
                    {filterControls}
                    {filterCount > 0 && (
                        <button type="button" onClick={clear}>
                            <X size={15} /> {t('Clear filters')}
                        </button>
                    )}
                </div>
            )}
            {selection && chosen.length > 0 && (
                <div
                    className="et-bulk"
                    role="toolbar"
                    aria-label={t('Bulk actions')}
                >
                    <span>
                        <Check size={15} />{' '}
                        {t(':count selected', { count: chosen.length })}
                    </span>
                    {!server && all && chosen.length < sorted.length && (
                        <button
                            type="button"
                            onClick={() => pick(sorted, true)}
                        >
                            {t('Select all :count', { count: sorted.length })}
                        </button>
                    )}
                    {bulk.map((a, i) => {
                        const Icon = a.icon;
                        return (
                            <button
                                type="button"
                                key={i}
                                disabled={a.disabled}
                                className={a.danger ? 'danger' : ''}
                                onClick={() => {
                                    a.run(chosen);
                                    tick(new Map());
                                }}
                            >
                                {Icon && <Icon size={15} aria-hidden />}
                                {a.label}
                            </button>
                        );
                    })}
                    <button
                        type="button"
                        aria-label={t('Clear selection')}
                        onClick={() => tick(new Map())}
                    >
                        <X size={15} />
                    </button>
                </div>
            )}
            <div
                className="et-scroll"
                data-mode={mode}
                style={scrolling ? { maxHeight: height } : undefined}
                ref={scroller}
                tabIndex={0}
                role="region"
                aria-label={t('Table: :title', { title })}
            >
                {phone ? (
                    <div
                        className="et-cards"
                        role="list"
                        aria-label={t('Records: :title', { title })}
                    >
                        {selection && (
                            <label className="et-card-select-all">
                                <input
                                    type="checkbox"
                                    aria-label={
                                        scrolling
                                            ? t('Select loaded rows')
                                            : t('Select page')
                                    }
                                    checked={all}
                                    disabled={!visible.length}
                                    ref={(x) => {
                                        if (x) x.indeterminate = some && !all;
                                    }}
                                    onChange={() => pick(visible, !all)}
                                />
                                {scrolling
                                    ? t('Select loaded rows')
                                    : t('Select page')}
                            </label>
                        )}
                        {visible.map((row) => {
                            const menuItems = actions?.(row);
                            const detail = renderDetail?.(row);
                            return (
                                <Panel
                                    key={row.id}
                                    className="et-card"
                                    role="listitem"
                                    data-active={
                                        checked.has(row.id) ||
                                        menu?.id === row.id
                                    }
                                >
                                    <div className="et-card-head">
                                        {selection && (
                                            <input
                                                type="checkbox"
                                                aria-label={t('Select :name', {
                                                    name: name(row),
                                                })}
                                                checked={checked.has(row.id)}
                                                onChange={(e) =>
                                                    pick(
                                                        [row],
                                                        e.target.checked,
                                                    )
                                                }
                                            />
                                        )}
                                        <div
                                            className="et-card-title"
                                            data-column={phoneTitle?.key}
                                        >
                                            {phoneTitle
                                                ? phoneTitle.render
                                                    ? phoneTitle.render(row)
                                                    : phoneTitle.value(row)
                                                : t('Record')}
                                        </div>
                                        {actions && (
                                            <div className="et-action">
                                                {menuItems?.length ? (
                                                    <Button
                                                        variant="icon"
                                                        aria-label={t(
                                                            'Actions for :name',
                                                            { name: name(row) },
                                                        )}
                                                        aria-expanded={
                                                            menu?.id === row.id
                                                        }
                                                        aria-haspopup="menu"
                                                        onClick={(e) =>
                                                            setMenu({
                                                                id: row.id,
                                                                anchor: e.currentTarget,
                                                            })
                                                        }
                                                    >
                                                        <EllipsisVertical
                                                            size={18}
                                                            aria-hidden
                                                        />
                                                    </Button>
                                                ) : (
                                                    <span
                                                        aria-label={t(
                                                            'No permitted actions',
                                                        )}
                                                    >
                                                        —
                                                    </span>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                    {phoneMeta.length > 0 && (
                                        <dl className="et-card-meta">
                                            {phoneMeta.map((c) => (
                                                <div
                                                    key={c.key}
                                                    data-column={c.key}
                                                >
                                                    <dt>{c.label}</dt>
                                                    <dd
                                                        data-align={alignment.get(
                                                            c.key,
                                                        )}
                                                    >
                                                        {c.render
                                                            ? c.render(row)
                                                            : c.value(row)}
                                                    </dd>
                                                </div>
                                            ))}
                                        </dl>
                                    )}
                                    {detail != null && (
                                        <div className="et-card-detail">
                                            {detail}
                                        </div>
                                    )}
                                </Panel>
                            );
                        })}
                    </div>
                ) : (
                    <table aria-label={title}>
                        <thead>
                            <tr>
                                {selection && (
                                    <th className="et-check">
                                        <input
                                            type="checkbox"
                                            aria-label={
                                                scrolling
                                                    ? t('Select loaded rows')
                                                    : t('Select page')
                                            }
                                            checked={all}
                                            disabled={!visible.length}
                                            ref={(x) => {
                                                if (x)
                                                    x.indeterminate =
                                                        some && !all;
                                            }}
                                            onChange={() => pick(visible, !all)}
                                        />
                                    </th>
                                )}
                                {shown.map((c) => {
                                    const active =
                                        q.sort?.key === c.key ? q.sort : null;
                                    const Icon = !active
                                        ? ChevronsUpDown
                                        : active.dir === 'asc'
                                          ? ArrowUp
                                          : ArrowDown;
                                    return (
                                        <th
                                            key={c.key}
                                            data-column={c.key}
                                            scope="col"
                                            data-align={alignment.get(c.key)}
                                            aria-sort={
                                                active
                                                    ? active.dir === 'asc'
                                                        ? 'ascending'
                                                        : 'descending'
                                                    : 'none'
                                            }
                                        >
                                            {c.sortable === false ? (
                                                <span className="et-static">
                                                    {c.label}
                                                </span>
                                            ) : (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        sortBy(c.key)
                                                    }
                                                >
                                                    {c.label}
                                                    <Icon size={13} />
                                                </button>
                                            )}
                                        </th>
                                    );
                                })}
                                {actions && (
                                    <th scope="col" className="et-action">
                                        {t('Actions')}
                                    </th>
                                )}
                            </tr>
                        </thead>
                        <tbody>
                            {visible.map((row) => {
                                const menuItems = actions?.(row);
                                const detail = renderDetail?.(row);
                                return (
                                    <Fragment key={row.id}>
                                        <tr
                                            data-active={
                                                checked.has(row.id) ||
                                                menu?.id === row.id ||
                                                activeRowId === row.id
                                            }
                                        >
                                            {selection && (
                                                <td className="et-check">
                                                    <input
                                                        type="checkbox"
                                                        aria-label={t(
                                                            'Select :name',
                                                            { name: name(row) },
                                                        )}
                                                        checked={checked.has(
                                                            row.id,
                                                        )}
                                                        onChange={(e) =>
                                                            pick(
                                                                [row],
                                                                e.target
                                                                    .checked,
                                                            )
                                                        }
                                                    />
                                                </td>
                                            )}
                                            {shown.map((c) => (
                                                <td
                                                    key={c.key}
                                                    data-column={c.key}
                                                    data-align={alignment.get(
                                                        c.key,
                                                    )}
                                                >
                                                    {c.render
                                                        ? c.render(row)
                                                        : c.value(row)}
                                                </td>
                                            ))}
                                            {actions && (
                                                <td className="et-action">
                                                    {menuItems?.length ? (
                                                        <button
                                                            type="button"
                                                            aria-label={t(
                                                                'Actions for :name',
                                                                {
                                                                    name: name(
                                                                        row,
                                                                    ),
                                                                },
                                                            )}
                                                            aria-expanded={
                                                                menu?.id ===
                                                                row.id
                                                            }
                                                            aria-haspopup="menu"
                                                            onClick={(e) =>
                                                                setMenu({
                                                                    id: row.id,
                                                                    anchor: e.currentTarget,
                                                                })
                                                            }
                                                        >
                                                            <EllipsisVertical
                                                                size={18}
                                                            />
                                                        </button>
                                                    ) : (
                                                        <span
                                                            aria-label={t(
                                                                'No permitted actions',
                                                            )}
                                                        >
                                                            —
                                                        </span>
                                                    )}
                                                </td>
                                            )}
                                        </tr>
                                        {detail != null && (
                                            <tr className="et-detail">
                                                <td
                                                    colSpan={
                                                        shown.length +
                                                        Number(!!selection) +
                                                        Number(!!actions)
                                                    }
                                                >
                                                    {detail}
                                                </td>
                                            </tr>
                                        )}
                                    </Fragment>
                                );
                            })}
                        </tbody>
                    </table>
                )}
                {more && (
                    <div className="et-sentinel" ref={sentinel} aria-hidden />
                )}
            </div>
            {!visible.length && (
                <p className="et-empty">
                    {rows.length || total
                        ? t('No records match your filters.')
                        : (empty ?? t('No records yet.'))}
                </p>
            )}
            {menu && selected && available.length > 0 && (
                <RowMenu
                    anchor={menu.anchor}
                    label={name(selected)}
                    actions={available}
                    close={() => setMenu(null)}
                />
            )}
            <footer className="et-pager">
                <span aria-live="polite">
                    {scrolling
                        ? t(':count of :total loaded', {
                              count: visible.length,
                              total,
                          })
                        : t(':first–:last of :total', { first, last, total })}
                </span>
                {!scrolling && (
                    <label>
                        {t('Rows')}
                        <input
                            className="et-per"
                            type="number"
                            inputMode="numeric"
                            min={1}
                            max={maxPageSize}
                            list={identity + '-sizes'}
                            aria-label={t('Rows per page')}
                            value={perDraft ?? String(q.perPage)}
                            onFocus={(e) => e.target.select()}
                            onChange={(e) => {
                                const type = (e.nativeEvent as InputEvent)
                                    .inputType;
                                // A datalist pick has no typing event: commit it at once.
                                if (
                                    type === undefined ||
                                    type === 'insertReplacementText'
                                )
                                    commitPer(e.target.value);
                                else setPerDraft(e.target.value);
                            }}
                            onBlur={(e) => {
                                if (perDraft !== null)
                                    commitPer(e.target.value);
                            }}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter')
                                    commitPer(e.currentTarget.value);
                                if (e.key === 'Escape') setPerDraft(null);
                            }}
                        />
                        <datalist id={identity + '-sizes'}>
                            {sizes.map((n) => (
                                <option key={n} value={n} />
                            ))}
                        </datalist>
                    </label>
                )}
                {pages > 1 && (
                    <nav className="et-pages" aria-label={t('Pagination')}>
                        <button
                            type="button"
                            disabled={page === 1}
                            aria-label={t('First page')}
                            onClick={() => go(1)}
                        >
                            <ChevronsLeft />
                        </button>
                        <button
                            type="button"
                            disabled={page === 1}
                            aria-label={t('Previous page')}
                            onClick={() => go(page - 1)}
                        >
                            <ChevronLeft />
                        </button>
                        {pageItems(page, pages).map((n, i) =>
                            n === 'gap' ? (
                                <span
                                    className="et-gap"
                                    key={'gap' + i}
                                    aria-hidden
                                >
                                    …
                                </span>
                            ) : (
                                <button
                                    type="button"
                                    key={n}
                                    aria-label={t('Page :number', {
                                        number: n,
                                    })}
                                    aria-current={
                                        n === page ? 'page' : undefined
                                    }
                                    onClick={() => go(n)}
                                >
                                    {n}
                                </button>
                            ),
                        )}
                        <button
                            type="button"
                            disabled={page === pages}
                            aria-label={t('Next page')}
                            onClick={() => go(page + 1)}
                        >
                            <ChevronRight />
                        </button>
                        <button
                            type="button"
                            disabled={page === pages}
                            aria-label={t('Last page')}
                            onClick={() => go(pages)}
                        >
                            <ChevronsRight />
                        </button>
                    </nav>
                )}
            </footer>
        </section>
    );
}
