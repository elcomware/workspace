import { usePage } from '@inertiajs/react';
import { ElcomwareLogo } from '@/components/design-system/ElcomwareLogo';
import React from 'react';
import { type Lang } from '../lib/model';
import { Glyph } from './Glyph';
import { Socials, Contacts } from './Contact';
import {
    menuHref,
    publicContact,
    type MenuConfig,
    type MenuGroup,
} from '../lib/menus';
import { siteImage, siteImageFile } from '@/lib/media-slots';

function MenuIcon({
    item,
    size,
}: {
    item: { id: string; icon: string };
    size: number;
}) {
    const { menuIcons } = usePage<{ menuIcons?: Record<string, string> }>()
        .props;
    const src = menuIcons?.[item.id];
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
    const href = (link: string) => menuHref(link, lang);
    const columns = group.columns.filter((c) => !c.hidden);
    const fr = lang === 'fr',
        personal = group.id === 'workspace';
    const comparison =
        group.id === 'services'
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
                href={href(group.href)}
            >
                {label}
            </a>
        );
    const all: Record<string, string> = fr
        ? {
              journal: 'Toutes les ressources',
              services: 'Tous les services',
              work: 'Voir tous les projets',
              about: 'À propos d’Elcomware',
          }
        : {
              journal: 'All resources',
              services: 'All services',
              work: 'View all projects',
              about: 'About Elcomware',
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
                                        href={href(c.href)}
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
                                            href={href(l.href)}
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
                                href={href(group.href)}
                            >
                                <img
                                    src={siteImage('studio', 1024)}
                                    loading="lazy"
                                    alt=""
                                />
                                <span>
                                    {fr
                                        ? 'Découvrir le studio'
                                        : 'Explore the studio'}
                                </span>
                                <Glyph name="arrow" size={18} />
                            </a>
                        )}
                    </div>
                    {!personal && group.href && (
                        <div className="panel-end">
                            <a href={href(group.href)}>
                                <MenuIcon item={group} size={17} />
                                {all[group.id] || group[lang]}
                            </a>
                            {comparison && (
                                <a
                                    className="nav-compare"
                                    data-nav-id={comparison.id}
                                    href={href(comparison.href)}
                                >
                                    <MenuIcon item={comparison} size={18} />
                                    {comparison[lang]}
                                </a>
                            )}
                            {group.id !== 'about' && !cta.hidden && (
                                <a href={href(cta.href)}>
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
    const fr = lang === 'fr',
        home = '/' + lang + '/',
        href = (link: string) => menuHref(link, lang);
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
                    <a href={href(cta.href)} className="btn">
                        <MenuIcon item={cta} size={21} />
                        {cta[lang]}
                    </a>
                </div>
            </div>
        );
    }
    if (slot === 'rail') {
        const quick = [
            ['services', 'layers', 'Services', 'Services'],
            ['pricing', 'plans', 'Compare', 'Choisir'],
            ['resources', 'tool', 'Tools', 'Outils'],
            ['contact', 'messages', 'Contact', 'Contact'],
        ];
        return (
            <>
                {quick.map(([url, icon, en, label]) => (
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
                        {fr ? label : en}
                    </a>
                ))}
                <a
                    href="#top"
                    className="ew-top"
                    aria-label={fr ? 'Haut de page' : 'Back to top'}
                >
                    <Glyph name="up" size={22} />
                    {fr ? 'Haut' : 'Top'}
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
                    <a className="btn" href={href(config.cta.href)}>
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
                        <ElcomwareLogo lang={lang} />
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
                                        <a href={href(g.href)}>
                                            <MenuIcon item={g} size={17} />
                                            {g[lang]}
                                        </a>
                                    </h3>
                                    {g.columns
                                        .filter((c) => !c.hidden)
                                        .flatMap((c) =>
                                            c.links
                                                .filter((l) => !l.hidden)
                                                .map((l) => (
                                                    <a
                                                        className="foot-link"
                                                        href={href(l.href)}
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
                <a href={home + 'privacy/'}>
                    {fr ? 'Confidentialité' : 'Privacy'}
                </a>
                <a href="#top" className="foot-up">
                    {fr ? 'Haut de page' : 'Back to top'}
                    <Glyph name="up" size={17} />
                </a>
            </div>
        </>
    );
}
