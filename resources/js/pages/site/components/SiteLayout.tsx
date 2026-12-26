import { useT } from '@/lib/i18n';
import { ElcomwareLogo } from '@/components/design-system/ElcomwareLogo';
import { Head, usePage } from '@inertiajs/react';
import {
    briefAcquisitionQuery,
    briefOfferSourceQuery,
} from '../lib/briefAttribution';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import '@styles/site/site.css';
import './navigation.css';
import { watchFormats } from '../lib/formats';
import {
    defaultMenus,
    menuItemHref,
    publishedShortcuts,
    type MenuConfig,
    type PublicContact,
} from '../lib/menus';
import { publicEditorialHref, type PublicEntry, type Lang } from '../lib/model';
import { Glyph } from './Glyph';
import { Directory, MenuIcon } from './Directory';
import { PrivacyControl } from './PrivacyControl';
import {
    readPublicTheme,
    readPrivacyPreferences,
    rememberPublicTheme,
    type PrivacyPreferences,
} from '../lib/privacy';

// Port of the prototype's layouts/Site.astro and site/directoryClient.ts:
// masthead with mega menus, locale picker, theme switch, mobile menu, quick
// links rail, closing invitation and footer around the page content.
export interface SiteLayoutProps {
    lang: Lang;
    path: string;
    title: string;
    description?: string;
    contact?: PublicContact | null;
    children: ReactNode;
    canvas?: boolean;
}

/** Props every public site page receives from WebsiteController. */
export interface SitePageProps {
    lang: Lang;
    path: string;
    contact?: PublicContact | null;
    signedIn?: boolean;
}

/** Public pages render their own chrome instead of the workspace shell. */
export const ownLayout: never[] = [];

const locales: { id: Lang; label: string }[] = [
    { id: 'en', label: 'English' },
    { id: 'fr', label: 'Français' },
];

export function pairedPath(path: string, code: Lang) {
    if (!path || path === '404') return '/' + code + '/';
    return '/' + code + '/' + path + '/';
}

function readTheme(): 'light' | 'dark' {
    const fallback =
        document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
    try {
        return readPublicTheme(window.localStorage, fallback);
    } catch {
        return fallback;
    }
}

function LocalePicker({ lang, path }: { lang: Lang; path: string }) {
    const { t } = useT();
    const label = t('Language');
    const active = locales.find((l) => l.id === lang)!;
    const { url: pageUrl, props } = usePage<{
        editorialDetail?: PublicEntry;
    }>();
    const detail = props.editorialDetail;
    const target = (code: Lang) => {
        const server = typeof window === 'undefined';
        const destination = detail
            ? (publicEditorialHref(detail, code) ??
              (detail.paths == null && detail.published?.[code]?.title
                  ? pairedPath(path, code)
                  : pairedPath('', code)))
            : pairedPath(path, code);
        if (server && path !== 'contact') return destination;

        const base = server ? 'https://relative.invalid' : location.origin;
        const url = new URL(destination, base);
        const current = server
            ? new URL(pageUrl, base).searchParams
            : new URLSearchParams(location.search);

        for (const key of [
            'service',
            'goal',
            'offers',
            'slug',
            'category',
            'job',
        ]) {
            const value = current.get(key);

            if (value && /^[a-zA-Z0-9_,-]{1,700}$/.test(value)) {
                url.searchParams.set(key, value);
            }
        }

        // Don't carry acquisition across unrelated pages or persist it.
        if (path === 'contact') {
            for (const [key, value] of briefAcquisitionQuery(current))
                url.searchParams.set(key, value);
            for (const [key, value] of briefOfferSourceQuery(current))
                url.searchParams.set(key, value);
        }

        if (!server && /^#[\w-]+$/.test(location.hash)) {
            url.hash = location.hash;
        }

        return url.pathname + url.search + url.hash;
    };

    return (
        <div data-locale-picker>
            <details className="ew-language">
                <summary
                    title={active.label}
                    aria-label={label + ' · ' + active.label}
                >
                    <svg
                        className="icon icon-globe"
                        width={17}
                        height={17}
                        viewBox="0 0 24 24"
                        aria-hidden="true"
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="1.6"
                        strokeLinecap="round"
                        strokeLinejoin="round"
                    >
                        <path d="M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0ZM2 12h20M12 2a15 15 0 0 1 0 20 15 15 0 0 1 0-20Z" />
                    </svg>
                    {active.id.toUpperCase()}
                </summary>
                <div role="group" aria-label={label}>
                    {locales.map((c) => (
                        <a
                            key={c.id}
                            lang={c.id}
                            hrefLang={c.id}
                            dir="ltr"
                            href={target(c.id)}
                            aria-current={c.id === lang ? 'true' : undefined}
                        >
                            {c.label}
                        </a>
                    ))}
                </div>
            </details>
        </div>
    );
}

export function SiteLayout({
    lang,
    path,
    title,
    description,
    contact,
    children,
    canvas = false,
}: SiteLayoutProps) {
    const { t } = useT();
    const home = pairedPath('', lang);
    const studio = path === 'concepts/studio' || !path;
    const mast = useRef<HTMLElement>(null);
    const primary = useRef<HTMLElement>(null);
    const row = useRef<HTMLDivElement>(null);
    const toggle = useRef<HTMLButtonElement>(null);
    const [theme, setTheme] = useState<'light' | 'dark'>('light');
    const [privacyChoice, setPrivacyChoice] =
        useState<PrivacyPreferences | null>(null);
    const [menuOpen, setMenuOpen] = useState(false);
    const [passed, setPassed] = useState(false);
    const [compact, setCompact] = useState(false);

    useEffect(() => {
        const root = document.documentElement;
        root.classList.add('js');
        document.body.id = 'top';
        root.lang = lang;
        root.dir = 'ltr';
        const initial = readTheme();
        root.dataset.theme = initial;
        root.classList.toggle('dark', initial === 'dark');
        setTheme(initial);
    }, [lang]);

    useEffect(() => watchFormats(lang), [lang]);

    useEffect(() => {
        const sync = () => setPassed(window.scrollY > 24);
        sync();
        window.addEventListener('scroll', sync, { passive: true });

        return () => window.removeEventListener('scroll', sync);
    }, []);

    // Close menus on outside clicks, focus moves and Escape, like the prototype.
    useEffect(() => {
        const header = mast.current;
        if (!header || canvas) return;
        const dismiss = (except?: Element | null) => {
            for (const d of header.querySelectorAll<HTMLDetailsElement>(
                'details[open]',
            )) {
                if (d !== except) {
                    d.open = false;
                }
            }
        };
        const onHeaderClick = (e: MouseEvent) => {
            if (!(e.target instanceof Element)) {
                return;
            }

            if (e.target.closest('.mast-utility')) setMenuOpen(false);
            if (e.target.closest('summary')) {
                dismiss(e.target.closest('details'));
            }

            if (e.target.closest('a')) {
                dismiss();
                setMenuOpen(false);
            }
        };
        const onDocument = (e: Event) => {
            if (!(e.target instanceof Element)) {
                return;
            }

            if (!header.contains(e.target)) {
                setMenuOpen(false);
                dismiss();
            } else if (
                !e.target.closest('details') &&
                !e.target.closest('#menu-toggle')
            ) {
                dismiss();
            }
        };
        const onKey = (e: KeyboardEvent) => {
            if (e.key !== 'Escape') {
                return;
            }

            const opened =
                header.querySelector<HTMLDetailsElement>('details[open]');

            if (opened) {
                dismiss();
                opened.querySelector('summary')?.focus();
            } else {
                setMenuOpen((open) => {
                    if (open) {
                        toggle.current?.focus();
                    }

                    return false;
                });
            }
        };
        const media = matchMedia('(max-width:1150px)');
        const onMedia = () => {
            dismiss();
            setMenuOpen(false);
        };
        header.addEventListener('click', onHeaderClick);
        document.addEventListener('focusin', onDocument);
        document.addEventListener('click', onDocument);
        document.addEventListener('keydown', onKey);
        media.addEventListener('change', onMedia);

        return () => {
            header.removeEventListener('click', onHeaderClick);
            document.removeEventListener('focusin', onDocument);
            document.removeEventListener('click', onDocument);
            document.removeEventListener('keydown', onKey);
            media.removeEventListener('change', onMedia);
        };
    }, [canvas]);

    // A long custom label should trigger the compact menu instead of overlapping the logo.
    useEffect(() => {
        const measure = () => {
            const nav = primary.current;
            const line = row.current;

            if (!nav || !line || innerWidth <= 1150) {
                return;
            }

            mast.current?.classList.remove('compact');
            setCompact(
                nav.offsetHeight > line.clientHeight ||
                    line.scrollWidth > line.clientWidth + 2 ||
                    nav.scrollWidth > nav.clientWidth + 2 ||
                    nav.clientHeight > 70,
            );
        };
        window.addEventListener('resize', measure);
        void document.fonts.ready.then(measure);

        return () => window.removeEventListener('resize', measure);
    }, [canvas]);

    const switchTheme = () => {
        const next = theme === 'dark' ? 'light' : 'dark';
        const root = document.documentElement;
        root.dataset.theme = next;
        root.classList.toggle('dark', next === 'dark');
        setTheme(next);

        try {
            if (
                privacyChoice?.rememberAppearance ??
                readPrivacyPreferences(window.localStorage).rememberAppearance
            ) {
                rememberPublicTheme(window.localStorage, next);
            }
        } catch {
            /* The choice lasts for this page. */
        }
    };

    const mastClass = [
        'mast',
        studio ? 'overlay' : '',
        !path ? 'frontmast' : '',
        passed ? 'passed' : '',
        compact ? 'compact' : '',
    ]
        .filter(Boolean)
        .join(' ');
    const { menus, publicSocialImage } = usePage<{
        menus?: MenuConfig | null;
        publicSocialImage?: string | null;
    }>().props;
    const config = menus
        ? { ...menus, authoritative: true, contact: contact ?? menus.contact }
        : contact
          ? { ...defaultMenus, contact }
          : defaultMenus;
    const shortcuts = config.authoritative
        ? (config.utility ??
          publishedShortcuts(config, lang, ['contact', 'careers']))
        : null;

    return (
        <>
            <Head title={title + ' · Elcomware'}>
                {publicSocialImage && (
                    <meta
                        head-key="social-image"
                        property="og:image"
                        content={publicSocialImage}
                    />
                )}
                {publicSocialImage && (
                    <meta
                        head-key="social-card"
                        name="twitter:card"
                        content="summary_large_image"
                    />
                )}
                {description ? (
                    <meta name="description" content={description} />
                ) : null}
            </Head>
            {canvas ? (
                <main id="main" className="ew-edit-canvas" tabIndex={-1}>
                    {children}
                </main>
            ) : (
                <>
                    <a href="#main" className="skip">
                        {t('Skip to content')}
                    </a>
                    <header ref={mast} data-path={path} className={mastClass}>
                        <div className="mast-utility">
                            <div className="wrap">
                                <div className="utility-links">
                                    {shortcuts ? (
                                        shortcuts.map((item) => (
                                            <a
                                                key={item.id}
                                                href={menuItemHref(item, lang)}
                                            >
                                                <MenuIcon
                                                    item={item}
                                                    size={15}
                                                />
                                                {item[lang]}
                                            </a>
                                        ))
                                    ) : (
                                        <>
                                            <a
                                                href={pairedPath(
                                                    'contact',
                                                    lang,
                                                )}
                                            >
                                                <Glyph name="mail" size={15} />
                                                {t('Contact')}
                                            </a>
                                            <a
                                                href={pairedPath(
                                                    'careers',
                                                    lang,
                                                )}
                                            >
                                                <Glyph
                                                    name="briefcase"
                                                    size={15}
                                                />
                                                {t('Careers')}
                                            </a>
                                        </>
                                    )}
                                </div>
                                <div className="actions">
                                    <LocalePicker lang={lang} path={path} />
                                    <button
                                        id="theme"
                                        type="button"
                                        aria-label={t('Dark theme')}
                                        aria-pressed={theme === 'dark'}
                                        onClick={switchTheme}
                                    >
                                        <svg
                                            className="icon icon-sun"
                                            width={19}
                                            height={19}
                                            viewBox="0 0 24 24"
                                            aria-hidden="true"
                                            fill="none"
                                            stroke="currentColor"
                                            strokeWidth="1.6"
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                        >
                                            <path d="M17 12a5 5 0 1 1-10 0 5 5 0 1 1 10 0ZM12 1v2m0 18v2M1 12h2m18 0h2M4 4l1.5 1.5m13 13L20 20M4 20l1.5-1.5m13-13L20 4" />
                                        </svg>
                                        <svg
                                            className="icon icon-moon"
                                            width={19}
                                            height={19}
                                            viewBox="0 0 24 24"
                                            aria-hidden="true"
                                            fill="none"
                                            stroke="currentColor"
                                            strokeWidth="1.6"
                                            strokeLinecap="round"
                                            strokeLinejoin="round"
                                        >
                                            <path d="M21 14A9.3 9.3 0 0 1 10 3a9.3 9.3 0 1 0 11 11Z" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div ref={row} className="wrap mast-row">
                            <a
                                className="logo"
                                href={home}
                                aria-label={t('Elcomware home')}
                            >
                                <ElcomwareLogo adaptive />
                            </a>
                            <nav
                                ref={primary}
                                className="primary"
                                data-directory="primary"
                                aria-label={t('Main menu')}
                            >
                                <Directory
                                    slot="primary"
                                    lang={lang}
                                    path={path}
                                    config={config}
                                />
                            </nav>
                            <div className="actions">
                                <div
                                    className="access"
                                    data-directory="workspace"
                                >
                                    <Directory
                                        slot="workspace"
                                        lang={lang}
                                        path={path}
                                        config={config}
                                    />
                                </div>
                                <button
                                    ref={toggle}
                                    id="menu-toggle"
                                    type="button"
                                    aria-label={t('Menu')}
                                    aria-expanded={menuOpen}
                                    aria-controls="mobile-nav"
                                    onClick={() => {
                                        for (const d of mast.current!.querySelectorAll<HTMLDetailsElement>(
                                            'details[open]',
                                        )) {
                                            d.open = false;
                                        }

                                        setMenuOpen((open) => !open);
                                    }}
                                >
                                    <svg
                                        className="icon icon-menu"
                                        width={23}
                                        height={23}
                                        viewBox="0 0 24 24"
                                        aria-hidden="true"
                                        fill="none"
                                        stroke="currentColor"
                                        strokeWidth="1.6"
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                    >
                                        <path d="M2 7h20M2 16h20" />
                                    </svg>
                                    <svg
                                        className="icon icon-close"
                                        width={23}
                                        height={23}
                                        viewBox="0 0 24 24"
                                        aria-hidden="true"
                                        fill="none"
                                        stroke="currentColor"
                                        strokeWidth="1.6"
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                    >
                                        <path d="M4 4l16 16M4 20 20 4" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                        <nav
                            id="mobile-nav"
                            className={menuOpen ? 'open' : undefined}
                            aria-label={t('Mobile navigation')}
                        >
                            <div className="wrap" data-directory="mobile">
                                <Directory
                                    slot="mobile"
                                    lang={lang}
                                    path={path}
                                    config={config}
                                />
                            </div>
                        </nav>
                    </header>
                    <nav
                        className="ew-rail"
                        aria-label={t('Quick links')}
                        data-directory="rail"
                    >
                        <Directory
                            slot="rail"
                            lang={lang}
                            path={path}
                            config={config}
                        />
                    </nav>
                    <main id="main" tabIndex={-1}>
                        {children}
                    </main>
                    <div
                        className="foot ew-invitation"
                        data-directory="invitation"
                    >
                        <Directory
                            slot="invitation"
                            lang={lang}
                            path={path}
                            config={config}
                        />
                    </div>
                    <footer className="foot" data-directory="footer">
                        <Directory
                            slot="footer"
                            lang={lang}
                            path={path}
                            config={config}
                        />
                    </footer>
                    <PrivacyControl
                        lang={lang}
                        theme={theme}
                        onPreferenceChange={setPrivacyChoice}
                    />
                </>
            )}
        </>
    );
}
