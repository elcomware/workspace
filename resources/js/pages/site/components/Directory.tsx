import { useT } from '@/lib/i18n';
import { ElcomwareLogo } from '@/components/design-system/ElcomwareLogo';
import React from 'react';
import { type Lang } from '../lib/model';
import { Glyph } from './Glyph';
import { Socials, Contacts } from './Contact';
import {
    menuItemHref,
    publishedShortcuts,
    publicContact,
    type MenuConfig,
    type MenuGroup,
} from '../lib/menus';
import { siteImage, siteImageFile } from '@/lib/media-slots';

export function MenuIcon({
    item,
    size,
}: {
    item: { id: string; icon: string; iconMedia?: string | null };
    size: number;
}) {
    const src = item.iconMedia;
    if (typeof src !== 'string') return <Glyph name={item.icon} size={size} />;
    return (
        <svg width={size} height={size} viewBox="0 0 24 24" aria-hidden="true">
            <image href={src} width="24" height="24" />
        </svg>
    );
}

type Slot =
    | 'invitation'
    | 'rail'
    | 'primary'
    | 'mobile'
    | 'workspace'
    | 'footer';
export interface DirectoryProps {
    slot: Slot;
    lang: Lang;
    path: string;
    config: MenuConfig;
}
const covers: Record<string, string> = {
    'brand-work': 'kit',
    'web-work': 'technology-640',
    'software-work': 'console',
    'space-work': 'environment-640',
};

function Panel({
    group,
    lang,
    slot,
    cta,
}: {
    group: MenuGroup;
    lang: Lang;
    slot: Slot;
    cta: MenuConfig['cta'];
}) {
    const href = (item: { href: string; resolved?: boolean }) =>
        menuItemHref(item, lang);
    const columns = group.columns.filter((c) => !c.hidden);
    const { t } = useT();
    const personal = group.id === 'workspace';
    const comparison =
        group.id === 'services' && !group.resolved
            ? columns
                  .flatMap((c) => c.links)
                  .find((link) => link.id === 'estimate' && !link.hidden)
            : undefined;
    const leading = personal || slot === 'mobile';
    const label = (
        <>
            {leading && <MenuIcon item={group} size={19} />}
            <span>{group[lang]}</span>
        </>
    );
    if (!columns.length)
        return (
            <a
                className={personal ? 'nav-title access-direct' : 'nav-title'}
                href={href(group)}
            >
                {label}
            </a>
        );
    const all: Record<string, string> = {
        journal: t('All resources'),
        services: t('All services'),
        work: t('View all projects'),
        about: t('About Elcomware'),
    };
    return (
        <details
            className={'nav-group' + (personal ? ' workspace-menu' : '')}
            data-group={group.id}
        >
            <summary className="nav-title">
                {label}
                <Glyph name="down" size={15} className="nav-chevron" />
            </summary>
            <div
                className={'nav-panel' + (personal ? ' access-panel' : ' fly')}
            >
                <div className="panel-content">
                    <div
                        className="panel-grid"
                        style={
                            {
                                '--count': Math.min(columns.length, 4),
                            } as React.CSSProperties
                        }
                    >
                        {columns.map((c) => (
                            <section key={c.id} className="nav-col">
                                {!personal && (
                                    <a
                                        className={
                                            group.id === 'work' && covers[c.id]
                                                ? 'nav-heading nav-photo'
                                                : 'nav-heading'
                                        }
                                        href={href(c)}
                                    >
                                        {group.id === 'work' &&
                                            covers[c.id] && (
                                                <img
                                                    alt=""
                                                    src={siteImageFile(
                                                        covers[c.id],
                                                    )}
                                                    loading="lazy"
                                                />
                                            )}
                                        <MenuIcon item={c} size={23} />
                                        <span>{c[lang]}</span>
                                    </a>
                                )}
                                {c.links
                                    .filter(
                                        (l) => !l.hidden && l !== comparison,
                                    )
                                    .map((l) => (
                                        <a
                                            key={l.id}
                                            className="nav-destination"
                                            data-nav-id={l.id}
                                            href={href(l)}
                                        >
                                            <MenuIcon item={l} size={18} />
                                            <span>
                                                <strong>{l[lang]}</strong>
                                                {l.desc?.[lang] && (
                                                    <small>
                                                        {l.desc[lang]}
                                                    </small>
                                                )}
                                            </span>
                                        </a>
                                    ))}
                            </section>
                        ))}
                        {group.id === 'about' && (
                            <a
                                className="nav-still nav-photo"
                                href={href(group)}
                            >
                                <img
                                    src={siteImage('studio', 1024)}
                                    loading="lazy"
                                    alt=""
                                />
                                <span>
                                    {group.resolved
                                        ? group[lang]
                                        : t('Explore the studio')}
                                </span>
                                <Glyph name="arrow" size={18} />
                            </a>
                        )}
                    </div>
                    {!personal && group.href && (
                        <div className="panel-end">
                            <a href={href(group)}>
                                <MenuIcon item={group} size={17} />
                                {group.resolved
                                    ? group[lang]
                                    : all[group.id] || group[lang]}
                            </a>
                            {comparison && (
                                <a
                                    className="nav-compare"
                                    data-nav-id={comparison.id}
                                    href={href(comparison)}
                                >
                                    <MenuIcon item={comparison} size={18} />
                                    {comparison[lang]}
                                </a>
                            )}
                            {group.id !== 'about' && !cta.hidden && (
                                <a href={href(cta)}>
                                    <MenuIcon item={cta} size={17} />
                                    {cta[lang]}
                                </a>
                            )}
                        </div>
                    )}
                </div>
            </div>
        </details>
    );
}

export function Directory({ slot, lang, path, config }: DirectoryProps) {
    const [expanded, expand] = React.useState<string>();
    const { t } = useT();
    const home = '/' + lang + '/',
        href = (item: { href: string; resolved?: boolean }) =>
            menuItemHref(item, lang);
    const info = { ...publicContact, ...config.contact };
    if (slot === 'invitation') {
        const { cta } = config;
        if (
            cta.hidden ||
            [
                'contact',
                'careers',
                'discover',
                'develop',
                'deploy',
                'letterhead',
                'pricing',
            ].includes(path)
        )
            return null;
        return (
            <div className="close-story">
                <div className="wrap close-copy">
                    <h2>{cta.desc?.[lang] || cta[lang]}</h2>
                    <a href={href(cta)} className="btn">
                        <MenuIcon item={cta} size={21} />
                        {cta[lang]}
                    </a>
                </div>
            </div>
        );
    }
    if (slot === 'rail') {
        if (config.authoritative) {
            const links =
                config.rail ??
                publishedShortcuts(config, lang, [
                    'services',
                    'pricing',
                    'resources',
                    'contact',
                ]);
            return (
                <>
                    {links.map((item) => (
                        <a
                            key={item.id}
                            href={href(item)}
                            aria-current={
                                href(item).split(/[?#]/)[0] ===
                                home + path + '/'
                                    ? 'page'
                                    : undefined
                            }
                        >
                            <MenuIcon item={item} size={21} />
                            {item[lang]}
                        </a>
                    ))}
                    <a
                        href="#top"
                        className="ew-top"
                        aria-label={t('Back to top')}
                    >
                        <Glyph name="up" size={22} />
                        {t('Top')}
                    </a>
                </>
            );
        }
        const quick = [
            ['services', 'layers', t('Services')],
            ['pricing', 'plans', t('Compare')],
            ['resources', 'tool', t('Tools')],
            ['contact', 'messages', t('Contact')],
        ];
        return (
            <>
                {quick.map(([url, icon, label]) => (
                    <a
                        key={url}
                        href={
                            home +
                            url +
                            '/' +
                            (url === 'resources' ? '#tools' : '')
                        }
                        aria-current={
                            path === url ||
                            (url === 'services' &&
                                path.startsWith('services/')) ||
                            (url === 'resources' &&
                                [
                                    'discover',
                                    'develop',
                                    'deploy',
                                    'letterhead',
                                ].includes(path))
                                ? 'page'
                                : undefined
                        }
                    >
                        <Glyph name={icon} size={21} />
                        {label}
                    </a>
                ))}
                <a href="#top" className="ew-top" aria-label={t('Back to top')}>
                    <Glyph name="up" size={22} />
                    {t('Top')}
                </a>
            </>
        );
    }
    if (slot !== 'footer') {
        const links = config.header.filter(
            (g) =>
                !g.hidden &&
                (slot === 'mobile' ||
                    (g.id === 'workspace') === (slot === 'workspace')),
        );
        return (
            <>
                {links.map((group) => (
                    <Panel
                        key={group.id}
                        group={group}
                        slot={slot}
                        lang={lang}
                        cta={config.cta}
                    />
                ))}
                {slot === 'mobile' && !config.cta.hidden && (
                    <a className="btn" href={href(config.cta)}>
                        <MenuIcon item={config.cta} size={18} />
                        {config.cta[lang]}
                    </a>
                )}
            </>
        );
    }
    return (
        <>
            <div className="wrap footer-matrix">
                <div className="footer-brand">
                    <a href={home}>
                        <ElcomwareLogo />
                    </a>
                    <Contacts info={info} lang={lang} />
                    <Socials info={info} lang={lang} />
                    {config.tagline[lang] && <p>{config.tagline[lang]}</p>}
                </div>
                <div className="footer-nav">
                    {config.footer
                        .filter((g) => !g.hidden)
                        .map((g) => (
                            <section
                                key={g.id}
                                data-expanded={expanded === g.id}
                            >
                                <button
                                    className="foot-group"
                                    type="button"
                                    aria-expanded={expanded === g.id}
                                    aria-controls={'footer-' + g.id}
                                    onClick={() =>
                                        expand(
                                            expanded === g.id
                                                ? undefined
                                                : g.id,
                                        )
                                    }
                                >
                                    <MenuIcon item={g} size={17} />
                                    {g[lang]}
                                    <Glyph name="down" size={16} />
                                </button>
                                <div
                                    id={'footer-' + g.id}
                                    className="foot-group-items"
                                >
                                    <h3>
                                        <a href={href(g)}>
                                            <MenuIcon item={g} size={17} />
                                            {g[lang]}
                                        </a>
                                    </h3>
                                    {g.columns
                                        .filter((c) => !c.hidden)
                                        .flatMap((c) =>
                                            [
                                                ...(config.authoritative
                                                    ? [{ ...c, hidden: false }]
                                                    : []),
                                                ...c.links,
                                            ]
                                                .filter((l) => !l.hidden)
                                                .map((l) => (
                                                    <a
                                                        className="foot-link"
                                                        href={href(l)}
                                                        key={c.id + '-' + l.id}
                                                    >
                                                        <MenuIcon
                                                            item={l}
                                                            size={17}
                                                        />
                                                        <span>{l[lang]}</span>
                                                    </a>
                                                )),
                                        )}
                                </div>
                            </section>
                        ))}
                </div>
            </div>
            <div className="wrap footer-credit">
                <span>
                    © {new Date().getUTCFullYear()}{' '}
                    {info.organisation || 'Elcomware'}
                </span>
                <a href={home + 'privacy/'}>{t('Privacy')}</a>
                <a href="#top" className="foot-up">
                    {t('Back to top')}
                    <Glyph name="up" size={17} />
                </a>
            </div>
        </>
    );
}
