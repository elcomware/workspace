import { useT } from '@/lib/i18n';
import { Link, router, usePage } from '@inertiajs/react';
import {
    Bell,
    ChevronDown,
    Globe,
    LogOut,
    Menu,
    Monitor,
    Moon,
    PanelLeftClose,
    PanelLeftOpen,
    RefreshCw,
    Search,
    Sun,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { setQuickAppearance, useAppearance } from '@/hooks/use-appearance';
import { Button } from '@/components/design-system/Button';
import { update as updateLanguage } from '@/routes/language';
import { logout } from '@/routes';
import type { BreadcrumbItem } from '@/types';
import type { WorkspaceNavigation } from './navigation';
import { slotUrl } from '@/lib/media-slots';

type Props = {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
    navigation: WorkspaceNavigation;
};

function initials(name: string): string {
    return name
        .trim()
        .split(/\s+/)
        .slice(0, 2)
        .map((part) => part[0] ?? '')
        .join('')
        .toUpperCase();
}

/** Split an href or page url into its path and its navigation selection. */
function locate(href: string): { path: string; view: string } {
    const [path, query = ''] = href.split('#')[0].split('?');
    const params = new URLSearchParams(query);
    // Calendar is a view of My work, not another sidebar destination.
    if (/^\/work\/[^/]+\/my-work\/calendar$/.test(path)) {
        return { path: '/dashboard', view: 'mine' };
    }
    // Match AccessIndex: only the legacy units view overrides Settings tabs.
    // Other workspaces may use tab as a local view, not a canonical peer.
    if (/^\/work\/[^/]+\/access$/.test(path)) {
        const tab = params.get('tab');
        return {
            path,
            view:
                params.get('view') === 'units'
                    ? 'units'
                    : tab === 'access' || tab === 'permissions'
                      ? tab
                      : '',
        };
    }
    // Finance sections are sidebar peers; report view is a local subview.
    if (/^\/work\/[^/]+\/finance$/.test(path)) {
        return { path, view: params.get('section') ?? '' };
    }
    return { path, view: params.get('view') ?? params.get('section') ?? '' };
}

export function WorkspaceShell({
    children,
    breadcrumbs = [],
    navigation: model,
}: Props) {
    const { locale, t } = useT();

    useEffect(() => {
        document.documentElement.lang = locale;
    }, [locale]);
    const { url, props } = usePage();
    const { auth } = props;
    const changeLanguage = (value: string) => {
        if (value === locale) return;
        router.flushAll();
        router.patch(
            updateLanguage.url(),
            { locale: value },
            {
                preserveScroll: true,
                preserveState: false,
            },
        );
    };
    const { appearance, updateAppearance } = useAppearance();

    const { sections, alert, switcher, preferenceKey } = model;
    const flatItems = useMemo(
        () =>
            sections.flatMap((section) =>
                section.links.map((item) => ({
                    ...item,
                    group: section.name,
                })),
            ),
        [sections],
    );

    const here = locate(url);
    const preserveNavigationState = (item: {
        href: string;
        preserveWithinPage?: boolean;
    }) =>
        Boolean(
            item.preserveWithinPage && locate(item.href).path === here.path,
        );
    const current = useMemo(() => {
        const exact = flatItems.find((item) => {
            const target = locate(item.href);
            return target.path === here.path && target.view === here.view;
        });
        if (exact) return exact;
        // Unknown view or nested page: fall back to the module's main item.
        return flatItems.find((item) => {
            const target = locate(item.href);
            return (
                !target.view &&
                !item.exactOnly &&
                (here.path === target.path ||
                    here.path.startsWith(target.path + '/'))
            );
        });
    }, [flatItems, here.path, here.view]);

    const [open, setOpen] = useState(false);
    const [compact, setCompactState] = useState(false);
    const [search, setSearch] = useState('');
    const [expanded, setExpanded] = useState(
        current?.group || model.expanded || '',
    );
    const [accountOpen, setAccountOpen] = useState(false);
    const searchRef = useRef<HTMLInputElement>(null);
    const accountRef = useRef<HTMLDivElement>(null);

    // The collapsed sidebar is a per-browser preference, read after mount so
    // server and client render the same first frame.
    useEffect(() => {
        setCompactState(localStorage.getItem(preferenceKey) === 'compact');
    }, [preferenceKey]);
    const setCompact = (next: boolean) => {
        setCompactState(next);
        localStorage.setItem(preferenceKey, next ? 'compact' : 'full');
    };
    useEffect(() => {
        function onKey(event: KeyboardEvent) {
            if (
                (event.ctrlKey || event.metaKey) &&
                event.key.toLowerCase() === 'b' &&
                !(event.target as HTMLElement | null)?.closest(
                    'input, textarea, [contenteditable]',
                )
            ) {
                event.preventDefault();
                setCompactState((was) => {
                    localStorage.setItem(
                        preferenceKey,
                        was ? 'full' : 'compact',
                    );
                    return !was;
                });
            }
        }
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [preferenceKey]);

    useEffect(() => {
        setExpanded(current?.group || model.expanded || '');
    }, [current?.group, model.expanded]);

    useEffect(() => {
        function onKey(event: KeyboardEvent) {
            if (
                (event.ctrlKey || event.metaKey) &&
                event.key.toLowerCase() === 'k'
            ) {
                event.preventDefault();
                searchRef.current?.focus();
            }
        }
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);

    useEffect(() => {
        if (!accountOpen) return;
        function close(event: Event) {
            if (!accountRef.current?.contains(event.target as Node)) {
                setAccountOpen(false);
            }
        }
        function escape(event: KeyboardEvent) {
            if (event.key === 'Escape') setAccountOpen(false);
        }
        document.addEventListener('pointerdown', close);
        document.addEventListener('keydown', escape);
        return () => {
            document.removeEventListener('pointerdown', close);
            document.removeEventListener('keydown', escape);
        };
    }, [accountOpen]);

    const searchMatches = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return [];
        return [...flatItems, ...(model.searchItems ?? [])].filter(
            (item) =>
                item.label.toLowerCase().includes(q) ||
                item.group.toLowerCase().includes(q),
        );
    }, [flatItems, search, model.searchItems]);

    const title =
        current?.label ??
        breadcrumbs[breadcrumbs.length - 1]?.title ??
        (here.path.startsWith('/settings/') ? t('My account') : model.label);

    const userName = auth.user?.name ?? t('User');
    const userRole = model.role;
    const signOut = () => router.post(logout.url());

    return (
        // #workspace wraps the office app in the prototype (office.astro); shared
        // styles such as help tips are scoped to it.
        <div id="workspace">
            <div className={`ws-root${compact ? ' ws-compact' : ''}`}>
                {open && (
                    <button
                        type="button"
                        className="ws-scrim"
                        aria-label={t('Close navigation')}
                        onClick={() => setOpen(false)}
                    />
                )}
                <aside
                    id="workspace-sidebar"
                    className={`ws-nav${open ? ' ws-open' : ''}`}
                    role={open ? 'dialog' : undefined}
                    aria-modal={open || undefined}
                    aria-label={t('Workspace menu')}
                >
                    <div className="ws-logo">
                        <Link
                            className="ws-brand"
                            href={model.home}
                            aria-label={t('Elcomware: :area home', {
                                area: model.label,
                            })}
                        >
                            <img
                                src={
                                    slotUrl('brand.app_icon') ||
                                    '/android-chrome-192x192.png'
                                }
                                alt=""
                            />
                            <span>
                                {t('Elcomware')}
                                <small>{model.brand}</small>
                            </span>
                        </Link>
                        <button
                            type="button"
                            className="ws-collapse"
                            data-tip={
                                compact
                                    ? t('Expand sidebar (Ctrl B)')
                                    : t('Collapse sidebar (Ctrl B)')
                            }
                            aria-label={
                                compact
                                    ? t('Expand sidebar')
                                    : t('Collapse sidebar')
                            }
                            aria-keyshortcuts="Control+B Meta+B"
                            aria-pressed={compact}
                            onClick={() => setCompact(!compact)}
                        >
                            {compact ? (
                                <PanelLeftOpen size={17} />
                            ) : (
                                <PanelLeftClose size={17} />
                            )}
                        </button>
                        <button
                            type="button"
                            className="ws-close"
                            onClick={() => setOpen(false)}
                            aria-label={t('Close menu')}
                        >
                            <X />
                        </button>
                    </div>
                    <nav
                        aria-label={t('Navigation: :area', {
                            area: model.label,
                        })}
                    >
                        {sections.map(
                            ({ name, links, icon: GroupIcon, tone }, index) => {
                                const visible = expanded === name || !name;
                                return (
                                    <div
                                        key={name || 'home'}
                                        className="ws-group"
                                        data-grouped={Boolean(name)}
                                    >
                                        {name && (
                                            <button
                                                type="button"
                                                className="ws-group-toggle"
                                                data-active={
                                                    (current?.group === name &&
                                                        !visible) ||
                                                    undefined
                                                }
                                                aria-controls={
                                                    'ws-group-' + index
                                                }
                                                aria-expanded={visible}
                                                onClick={() =>
                                                    setExpanded(
                                                        visible ? '' : name,
                                                    )
                                                }
                                            >
                                                <span className="ws-group-label">
                                                    {GroupIcon && (
                                                        <span
                                                            className="ws-group-mark"
                                                            data-workspace={
                                                                tone
                                                            }
                                                            aria-hidden="true"
                                                        >
                                                            <GroupIcon
                                                                size={15}
                                                            />
                                                        </span>
                                                    )}
                                                    {name}
                                                </span>
                                                <ChevronDown
                                                    size={14}
                                                    aria-hidden="true"
                                                />
                                            </button>
                                        )}
                                        <div
                                            id={'ws-group-' + index}
                                            className={
                                                visible
                                                    ? 'ws-group-links'
                                                    : 'ws-group-links folded'
                                            }
                                        >
                                            {links.map(
                                                ({
                                                    key,
                                                    label,
                                                    href,
                                                    icon: Icon,
                                                    badge,
                                                    preserveWithinPage,
                                                }) => (
                                                    <Link
                                                        key={key}
                                                        href={href}
                                                        preserveState={preserveNavigationState(
                                                            {
                                                                href,
                                                                preserveWithinPage,
                                                            },
                                                        )}
                                                        onClick={() =>
                                                            setOpen(false)
                                                        }
                                                        data-tip={
                                                            compact
                                                                ? label
                                                                : undefined
                                                        }
                                                        aria-label={label}
                                                        aria-current={
                                                            current?.key === key
                                                                ? 'page'
                                                                : undefined
                                                        }
                                                    >
                                                        <Icon size={17} />
                                                        <span>{label}</span>
                                                        {badge != null &&
                                                            badge > 0 && (
                                                                <b>{badge}</b>
                                                            )}
                                                    </Link>
                                                ),
                                            )}
                                        </div>
                                    </div>
                                );
                            },
                        )}
                    </nav>
                    <a
                        className="ws-site"
                        href="/"
                        data-tip={compact ? t('View website') : undefined}
                    >
                        <Globe size={18} />
                        <span>{t('View website')}</span>
                    </a>
                </aside>

                <div className="ws-main" inert={open}>
                    <header className="ws-header">
                        <button
                            type="button"
                            className="ws-burger"
                            aria-label={t('Open navigation')}
                            aria-controls="workspace-sidebar"
                            aria-expanded={open}
                            onClick={() => setOpen(true)}
                        >
                            <Menu />
                        </button>
                        <div className="ws-crumb">
                            <Link href={model.home}>{model.label}</Link>
                            <span>/</span>
                            <strong>{title}</strong>
                        </div>
                        <div
                            className="ws-search"
                            onBlur={(event) => {
                                if (
                                    event.relatedTarget &&
                                    !event.currentTarget.contains(
                                        event.relatedTarget,
                                    )
                                ) {
                                    setSearch('');
                                }
                            }}
                            onKeyDown={(event) => {
                                if (!search.trim()) return;
                                const buttons = Array.from(
                                    event.currentTarget.querySelectorAll(
                                        'button',
                                    ),
                                );
                                if (!buttons.length) return;
                                const index = buttons.findIndex(
                                    (b) => b === event.target,
                                );
                                if (
                                    event.key === 'ArrowDown' ||
                                    event.key === 'ArrowUp'
                                ) {
                                    event.preventDefault();
                                    const next =
                                        index +
                                        (event.key === 'ArrowDown' ? 1 : -1);
                                    if (index < 0 && event.key === 'ArrowUp') {
                                        buttons[buttons.length - 1].focus();
                                    } else {
                                        (
                                            buttons[next] ?? searchRef.current
                                        )?.focus();
                                    }
                                }
                            }}
                        >
                            <Search size={18} />
                            <input
                                ref={searchRef}
                                type="search"
                                placeholder={model.search}
                                aria-label={model.search}
                                aria-keyshortcuts="Control+K Meta+K"
                                aria-controls={
                                    search.trim()
                                        ? 'workspace-results'
                                        : undefined
                                }
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Escape') {
                                        setSearch('');
                                    } else if (
                                        e.key === 'Enter' &&
                                        searchMatches.length > 0 &&
                                        !e.nativeEvent.isComposing
                                    ) {
                                        e.preventDefault();
                                        router.visit(searchMatches[0].href, {
                                            preserveState:
                                                preserveNavigationState(
                                                    searchMatches[0],
                                                ),
                                        });
                                        setSearch('');
                                    }
                                }}
                            />
                            {!search.trim() && <kbd>Ctrl K</kbd>}
                            {search.trim() && (
                                <div id="workspace-results">
                                    {searchMatches.length === 0
                                        ? t('No results')
                                        : searchMatches.map((item) => (
                                              <button
                                                  key={item.key}
                                                  type="button"
                                                  onClick={() => {
                                                      setSearch('');
                                                      router.visit(item.href, {
                                                          preserveState:
                                                              preserveNavigationState(
                                                                  item,
                                                              ),
                                                      });
                                                  }}
                                              >
                                                  <small>
                                                      {item.group ||
                                                          model.label}
                                                  </small>
                                                  {item.label}
                                              </button>
                                          ))}
                                </div>
                            )}
                        </div>
                        {alert && (
                            <Link
                                className="ws-alert"
                                href={alert.href}
                                data-tip={alert.title}
                                aria-label={alert.label}
                            >
                                <Bell size={18} />
                                {alert.active &&
                                    auth.user?.inbox_badge !== 'off' && <i />}
                            </Link>
                        )}
                        <div className="ac-menu" ref={accountRef}>
                            <button
                                type="button"
                                className="ws-person"
                                aria-expanded={accountOpen}
                                aria-label={t('Account menu for :name', {
                                    name: userName,
                                })}
                                onClick={() => setAccountOpen(!accountOpen)}
                            >
                                <span className="ac-avatar">
                                    {auth.user?.avatar ? (
                                        <img
                                            src={String(auth.user.avatar)}
                                            alt="Profile"
                                        />
                                    ) : (
                                        initials(userName)
                                    )}
                                </span>
                                <span className="ws-me">{userName}</span>
                                <ChevronDown size={14} />
                            </button>
                            <div
                                className="ac-pop ws-account"
                                hidden={!accountOpen}
                            >
                                <div className="ws-account-head">
                                    <span className="ac-avatar">
                                        {auth.user?.avatar ? (
                                            <img
                                                src={String(auth.user.avatar)}
                                                alt=""
                                            />
                                        ) : (
                                            initials(userName)
                                        )}
                                    </span>
                                    <span>
                                        <strong>{userName}</strong>
                                        <small>{userRole}</small>
                                        {auth.user?.email && (
                                            <small>
                                                {String(auth.user.email)}
                                            </small>
                                        )}
                                    </span>
                                </div>
                                {model.profile && (
                                    <div className="ws-well">
                                        {model.profile.map(
                                            ({ label, href, icon: Icon }) => (
                                                <Link
                                                    href={href}
                                                    key={href}
                                                    onClick={() =>
                                                        setAccountOpen(false)
                                                    }
                                                >
                                                    <Icon size={16} />
                                                    {label}
                                                </Link>
                                            ),
                                        )}
                                    </div>
                                )}
                                <div
                                    className="ws-well"
                                    role="group"
                                    aria-label={t('Language')}
                                >
                                    <span>{t('Language')}</span>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        lang="en"
                                        aria-pressed={locale === 'en'}
                                        onClick={() => changeLanguage('en')}
                                    >
                                        {t('English')}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        lang="fr"
                                        aria-pressed={locale === 'fr'}
                                        onClick={() => changeLanguage('fr')}
                                    >
                                        {t('Français')}
                                    </Button>
                                </div>
                                <div
                                    className="ws-theme-switch"
                                    role="radiogroup"
                                    aria-label={t('Theme')}
                                >
                                    {(
                                        [
                                            ['light', t('Light'), Sun],
                                            ['dark', t('Dark'), Moon],
                                            ['system', t('System'), Monitor],
                                        ] as const
                                    ).map(([mode, label, Icon]) => (
                                        <button
                                            key={mode}
                                            type="button"
                                            role="radio"
                                            aria-checked={appearance === mode}
                                            onClick={() => {
                                                if (auth.user) {
                                                    setQuickAppearance(
                                                        auth.user.id,
                                                        mode,
                                                    );
                                                }
                                                updateAppearance(mode);
                                            }}
                                        >
                                            <Icon size={15} />
                                            {t(label)}
                                        </button>
                                    ))}
                                </div>
                                <div className="ws-well">
                                    {switcher && (
                                        <label>
                                            {switcher.label}
                                            <select
                                                aria-label={t(
                                                    'Switch :option',
                                                    {
                                                        option: switcher.label.toLowerCase(),
                                                    },
                                                )}
                                                value={switcher.value}
                                                onChange={(e) => {
                                                    const option =
                                                        switcher.options.find(
                                                            (o) =>
                                                                o.value ===
                                                                e.target.value,
                                                        );
                                                    if (option) {
                                                        setAccountOpen(false);
                                                        router.visit(
                                                            option.href,
                                                        );
                                                    }
                                                }}
                                            >
                                                {switcher.options.map((o) => (
                                                    <option
                                                        key={o.value}
                                                        value={o.value}
                                                    >
                                                        {o.label}
                                                    </option>
                                                ))}
                                            </select>
                                        </label>
                                    )}
                                    {model.tools?.map(
                                        ({ label, href, icon: Icon }) => (
                                            <Link
                                                key={href}
                                                href={href}
                                                onClick={() =>
                                                    setAccountOpen(false)
                                                }
                                            >
                                                <Icon size={16} />
                                                {label}
                                            </Link>
                                        ),
                                    )}
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setAccountOpen(false);
                                            setSearch('');
                                            router.reload();
                                        }}
                                    >
                                        <RefreshCw size={16} />
                                        {t('Reload data')}
                                    </button>
                                </div>
                                <button
                                    type="button"
                                    className="ws-account-out"
                                    onClick={signOut}
                                >
                                    <LogOut size={16} />
                                    {t('Sign out')}
                                </button>
                            </div>
                        </div>
                    </header>
                    <main className="ws-canvas" tabIndex={-1}>
                        {current && !current.ownHeading && (
                            <div className="ws-heading">
                                <h1>{current.heading ?? current.label}</h1>
                            </div>
                        )}
                        {children}
                    </main>
                </div>
            </div>
        </div>
    );
}
