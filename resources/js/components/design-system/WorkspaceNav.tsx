import { Link, router } from '@inertiajs/react';
import {
    ChevronsUpDown,
    FolderOpen,
    PanelLeftClose,
    PanelLeftOpen,
    Search,
    type LucideIcon,
} from 'lucide-react';
import { useEffect, useId, useRef, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import './workspace-nav.css';
import { TabList } from './TabList';

export type WorkspaceItem = {
    label: string;
    href: string;
    icon: LucideIcon;
    active?: boolean;
    count?: number;
};

type Choice = {
    id: string;
    code: string;
    name: string;
    stage: string;
    href: string;
};
type Switcher = {
    choices: Choice[];
    current: string;
    all: { label: string; href: string };
    label: string;
};

function Switch({
    choices,
    current,
    all,
    label,
    storage,
    showName = false,
}: Switcher & { storage: string; showName?: boolean }) {
    const selected = choices.find((c) => c.id === current);
    const trigger = useRef<HTMLButtonElement>(null);
    const box = useRef<HTMLDivElement>(null);
    const [open, toggle] = useState(false);
    const [term, search] = useState('');
    const [index, highlight] = useState(0);
    const list = useId();
    const key = storage + '.recent';
    const [recent, setRecent] = useState<string[]>([]);
    useEffect(() => {
        try {
            const stored = localStorage.getItem(key)?.split(',') ?? [];
            setRecent(stored);
            localStorage.setItem(
                key,
                [current, ...stored.filter((id) => id !== current)]
                    .slice(0, 12)
                    .join(','),
            );
        } catch {
            setRecent([]);
        }
    }, [key, current]);
    const rank = (c: Choice) =>
        recent.includes(c.id) ? recent.indexOf(c.id) : 13;
    const options = [
        ...choices
            .filter((c) =>
                (c.code + ' ' + c.name + ' ' + c.stage)
                    .toLowerCase()
                    .includes(term.toLowerCase()),
            )
            .sort((a, b) => rank(a) - rank(b)),
        { name: all.label, href: all.href, stage: '', code: '', id: 'all' },
    ];
    useEffect(() => {
        if (!open) return;
        function close(e: Event) {
            if (
                !box.current?.contains(e.target as Node) &&
                !trigger.current?.contains(e.target as Node)
            )
                toggle(false);
        }
        document.addEventListener('pointerdown', close);
        document.addEventListener('focusin', close);
        return () => {
            document.removeEventListener('pointerdown', close);
            document.removeEventListener('focusin', close);
        };
    }, [open]);
    const rect = trigger.current?.getBoundingClientRect();
    return (
        <>
            <button
                className="wn-switch"
                type="button"
                ref={trigger}
                aria-haspopup="listbox"
                aria-expanded={open}
                title={label}
                aria-label={label}
                onClick={() => {
                    toggle(!open);
                    highlight(0);
                    search('');
                }}
            >
                <FolderOpen size={17} />
                <span>{showName ? selected?.name : selected?.code}</span>
                <ChevronsUpDown size={14} />
            </button>
            {open &&
                rect &&
                createPortal(
                    <div
                        className="wn-pop"
                        ref={box}
                        style={{
                            top: rect.bottom + 6,
                            left: Math.max(
                                8,
                                Math.min(innerWidth - 322, rect.left),
                            ),
                        }}
                    >
                        <label>
                            <Search size={15} />
                            <input
                                autoFocus
                                aria-label={label}
                                placeholder="Search by name or code"
                                role="combobox"
                                aria-expanded
                                aria-controls={list}
                                aria-activedescendant={list + '-' + index}
                                value={term}
                                onChange={(e) => {
                                    search(e.target.value);
                                    highlight(0);
                                }}
                                onKeyDown={(e) => {
                                    if (e.key === 'Escape') {
                                        toggle(false);
                                        trigger.current?.focus();
                                    }
                                    if (e.key === 'Enter') {
                                        e.preventDefault();
                                        toggle(false);
                                        router.visit(options[index].href);
                                    }
                                    if (
                                        e.key === 'ArrowDown' ||
                                        e.key === 'ArrowUp'
                                    ) {
                                        e.preventDefault();
                                        const next =
                                            (index +
                                                (e.key === 'ArrowUp' ? -1 : 1) +
                                                options.length) %
                                            options.length;
                                        highlight(next);
                                        document
                                            .getElementById(list + '-' + next)
                                            ?.scrollIntoView({
                                                block: 'nearest',
                                            });
                                    }
                                }}
                            />
                        </label>
                        <div role="listbox" id={list} aria-label={label}>
                            {options.map((c, i) => (
                                <Link
                                    role="option"
                                    aria-selected={current === c.id}
                                    tabIndex={-1}
                                    data-focus={i === index}
                                    id={list + '-' + i}
                                    href={c.href}
                                    key={c.id}
                                    onClick={() => toggle(false)}
                                    onMouseMove={() => highlight(i)}
                                >
                                    {c.code && (
                                        <>
                                            <i
                                                title={c.stage}
                                                data-stage={c.stage}
                                            />
                                            <b>{c.code}</b>
                                        </>
                                    )}
                                    {c.name}
                                </Link>
                            ))}
                        </div>
                    </div>,
                    document.body,
                )}
        </>
    );
}

export function WorkspaceNav({
    storageKey,
    label,
    items,
    footer = [],
    switcher,
    tools,
    horizontalHeader,
    children,
}: {
    /** Include the user and workspace id. */
    storageKey: string;
    label: string;
    items: WorkspaceItem[];
    footer?: WorkspaceItem[];
    switcher?: Switcher;
    tools?: ReactNode;
    /** Contextual horizontal nav with the same plan/project switcher in the page header. */
    horizontalHeader?: (switcher: ReactNode) => ReactNode;
    children: ReactNode;
}) {
    const [collapsed, setCollapsed] = useState(false);
    useEffect(() => {
        try {
            setCollapsed(localStorage.getItem(storageKey) === '1');
        } catch {
            setCollapsed(false);
        }
    }, [storageKey]);
    const links = useRef<HTMLDivElement>(null);
    const active = items.concat(footer).find((i) => i.active)?.href;
    useEffect(() => {
        const nav = links.current;
        const item = nav?.querySelector<HTMLElement>('[aria-current]');
        if (!nav || !item) return;
        const observer = new ResizeObserver(() => {
            if (nav.scrollWidth > nav.clientWidth)
                nav.scrollLeft =
                    item.offsetLeft -
                    nav.offsetLeft -
                    (nav.clientWidth - item.offsetWidth) / 2;
        });
        observer.observe(nav);
        return () => observer.disconnect();
    }, [active]);
    const horizontal = horizontalHeader != null;
    const planSwitcher = switcher ? (
        <Switch
            key={switcher.current}
            {...switcher}
            storage={storageKey}
            showName={horizontal}
        />
    ) : null;
    const tabId = useId();
    if (horizontal) {
        const views = items.concat(footer);
        const selected = active ?? views[0]?.href ?? '';
        return (
            <div
                className="wn-layout"
                data-collapsed={false}
                data-orientation="horizontal"
            >
                {horizontalHeader?.(planSwitcher)}
                <div className="ew-tab-frame">
                    <TabList
                        id={tabId}
                        label={label}
                        items={views.map((item) => ({
                            id: item.href,
                            href: item.href,
                            label: item.label,
                            icon: item.icon,
                            badge: item.count,
                            panelId: tabId + '-panel',
                        }))}
                        value={selected}
                        attached
                        currentPage
                    />
                    <div
                        id={tabId + '-panel'}
                        role="tabpanel"
                        aria-labelledby={tabId + '-tab-' + selected}
                        className="wn-content ew-tab-panel"
                    >
                        {children}
                    </div>
                </div>
            </div>
        );
    }
    const Collapse = collapsed ? PanelLeftOpen : PanelLeftClose;
    const action = collapsed ? 'Expand navigation' : 'Collapse navigation';
    function render({ label, href, active, count, icon: Icon }: WorkspaceItem) {
        return (
            <Link
                className="wn-link"
                key={label}
                title={label + (count != null ? ' · ' + count : '')}
                aria-label={label + (count != null ? ' · ' + count : '')}
                href={href}
                aria-current={active ? 'page' : undefined}
            >
                <Icon size={17} />
                <span>{label}</span>
                {count != null && <b>{count}</b>}
            </Link>
        );
    }
    return (
        <div
            className="wn-layout"
            data-collapsed={collapsed}
            data-orientation="rail"
        >
            <nav className="wn-rail" aria-label={label}>
                <div className="wn-top">
                    {planSwitcher}
                    <button
                        type="button"
                        className="wn-collapse"
                        title={action}
                        aria-label={action}
                        onClick={() => {
                            setCollapsed(!collapsed);
                            try {
                                localStorage.setItem(
                                    storageKey,
                                    collapsed ? '0' : '1',
                                );
                            } catch {
                                // Keep the current navigation usable without storage.
                            }
                        }}
                    >
                        <Collapse size={16} />
                    </button>
                </div>
                {tools}
                <div className="wn-links" ref={links}>
                    {items.map(render)}
                    <div className="wn-space" />
                    {footer.map(render)}
                </div>
            </nav>
            <div className="wn-content">{children}</div>
        </div>
    );
}

export function SectionAction({ children }: { children: ReactNode }) {
    const [host, setHost] = useState<HTMLElement | null>(null);
    useEffect(() => {
        setHost(document.getElementById('workspace-section-action'));
    }, []);
    return host ? createPortal(children, host) : null;
}
