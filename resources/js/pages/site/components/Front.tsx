import { Section } from './PageSection';
import type { PageBlock } from '../lib/page-blocks';
import React, { useEffect, useRef, useState } from 'react';
import {
    ArrowUpRight,
    MoveRight,
    ClipboardList,
    Check,
    Plus,
    Minus,
    X,
    ChevronLeft,
    ChevronRight,
    Pause,
    Play,
} from 'lucide-react';
import {
    bodyHTML,
    hasRichMarkup,
} from '@/components/design-system/documentMarkup';
import { Glyph } from './Glyph';
import { ToolShowcase } from './ToolShowcase';
import { entries, useEntries } from '../lib/content';
import { plannerEstimate, startingPrice } from '../lib/planner-estimate';
import {
    offerDetailPath,
    money,
    type Lang,
    type PublicEntry,
} from '../lib/model';
import { siteImage, siteImageSet, slot, slotUrl } from '@/lib/media-slots';

const images = ['studio', 'school', 'environment', 'technology', 'identity'];
function Pic({
    name,
    alt = '',
    priority = false,
}: {
    name: string;
    alt?: string;
    priority?: boolean;
}) {
    if (/^(https?:\/\/|\/storage\/)/.test(name))
        return (
            <img src={name} alt={alt} loading={priority ? 'eager' : 'lazy'} />
        );
    if (['kit', 'console', 'atelier'].includes(name))
        return (
            <img
                src={siteImage(name)}
                width={name === 'atelier' ? 1942 : 2048}
                height={name === 'atelier' ? 809 : 2048}
                alt={alt}
                loading={priority ? 'eager' : 'lazy'}
                fetchPriority={priority ? 'high' : 'auto'}
            />
        );
    const picture = siteImageSet(images.includes(name) ? name : 'studio', 1024);
    return (
        <img
            alt={alt}
            src={picture.src}
            srcSet={picture.srcSet}
            sizes={
                priority
                    ? '(max-width: 900px) 100vw, 53vw'
                    : '(max-width: 740px) 100vw, 38vw'
            }
            width="1536"
            height="1024"
            loading={priority ? 'eager' : 'lazy'}
        />
    );
}

type FrontProps = {
    blocks?: PageBlock[];
    lang: Lang;
    view?: 'home' | 'pricing';
};
const serviceIcons = ['compass', 'layers', 'rocket'];
function catalogue(content: PublicEntry[]) {
    const group = (kind: PublicEntry['kind']) =>
        content.filter((e) => e.kind === kind && e.published);
    const services = ['identity', 'technology', 'environment'].flatMap((id) =>
        group('service').filter((item) => item.id === id),
    );
    return { services, offers: group('offer') };
}

export function Front({ blocks, lang, view = 'home' }: FrontProps) {
    const content = useEntries();
    const offline = false;
    // A same-origin CMS preview may replace one record in memory. Keep the
    // override across normal public refreshes and never send it to the API.
    const [proof, setProof] = useState<Pick<
        PublicEntry,
        'id' | 'published'
    > | null>(null);
    useEffect(() => {
        const token =
            window.parent !== window &&
            new URLSearchParams(location.search).get('layout-preview');
        if (!token || view !== 'home') return;
        const receive = (e: MessageEvent) => {
            if (
                e.origin !== location.origin ||
                e.source !== window.parent ||
                e.data?.layoutToken !== token
            )
                return;
            const draft = e.data.proof;
            if (!draft || !['home', 'story'].includes(draft.id)) return;
            const text = draft.content?.[lang];
            if (
                !text ||
                [text.title, text.summary, text.body, draft.content.image].some(
                    (value) => typeof value !== 'string',
                )
            )
                return;
            setProof({ id: draft.id, published: draft.content });
        };
        window.addEventListener('message', receive);
        return () => window.removeEventListener('message', receive);
    }, [lang, view]);
    useEffect(() => {
        if (proof) document.dispatchEvent(new Event('ew:content-ready'));
    }, [proof]);
    useEffect(() => {
        document.getElementById('front')?.setAttribute('data-hydrated', 'true');
        document.dispatchEvent(new Event('ew:hydrated'));
    }, []);
    return (
        <div className="front">
            {offline && (
                <div className="fr-offline">
                    {lang === 'en'
                        ? 'Showing the saved preview. Live updates will resume when connected.'
                        : 'Aperçu enregistré. Mise à jour à la reconnexion.'}
                </div>
            )}
            {view === 'pricing' ? (
                <Planner lang={lang} content={content} />
            ) : (
                <Home
                    blocks={blocks}
                    lang={lang}
                    content={
                        proof
                            ? [
                                  ...content.filter(
                                      (entry) => entry.id !== proof.id,
                                  ),
                                  {
                                      id: proof.id,
                                      kind:
                                          proof.id === 'story'
                                              ? 'story'
                                              : 'home',
                                      updated: '',
                                      published: proof.published,
                                  },
                              ]
                            : content
                    }
                />
            )}
        </div>
    );
}

type PageProps = { lang: Lang; content: PublicEntry[] };

function Home({
    lang,
    content,
    blocks,
}: PageProps & Pick<FrontProps, 'blocks'>) {
    const t = (en: string, fr: string) => (lang === 'en' ? en : fr);
    const root = '/' + lang + '/';
    const [scene, setScene] = useState('home');
    const [focus, setFocus] = useState('');
    const dialog = useRef<HTMLDialogElement>(null);
    const get = (id: string) =>
        content.find((e) => e.id === id)?.published ??
        entries.find((e) => e.id === id)!.published!;
    const { services, offers } = catalogue(content);
    const home = get('home'),
        story = get('story');
    const notes = content
        .filter((e) => e.kind === 'article' && e.published)
        .sort(
            (a, b) =>
                (Date.parse(b.updated) || 0) - (Date.parse(a.updated) || 0),
        )
        .slice(0, 4);
    const opened = content.find((e) => e.id === focus && e.published);
    const brief = (service = 'unsure') => root + 'contact/?service=' + service;
    const paths: Record<
        string,
        {
            action: string;
            description: string;
            headline: string;
            example: string;
            caption: string;
        }
    > = {
        identity: {
            action: t('Clarify our identity', 'Définir notre identité'),
            description: t(
                'Brand, templates and media',
                'Identité, modèles et médias',
            ),
            headline: t(
                'Put purpose into words.',
                'Exprimer votre raison d’être.',
            ),
            example: t(
                'One introduction for a whole team',
                'Une présentation commune',
            ),
            caption: t(
                'An association describes its work differently in every grant application. We help its members write a shared introduction they can adapt for each funder.',
                'Une association présente son travail différemment dans chaque demande de subvention. Nous aidons ses membres à rédiger une présentation à adapter à chaque bailleur.',
            ),
        },
        technology: {
            action: t(
                'Build a digital workflow',
                'Concevoir un processus numérique',
            ),
            description: t(
                'Websites, portals and software',
                'Sites, portails et logiciels',
            ),
            headline: t('Tools built to fit.', 'Des outils sur mesure.'),
            example: t(
                'One place to track repairs',
                'Un seul outil pour suivre les réparations',
            ),
            caption: t(
                'Maintenance requests arrive by phone, email and paper. We build a shared register so staff can see who owns each repair and when it’s due.',
                'Les demandes arrivent par téléphone, par courriel et sur papier. Nous créons un registre partagé qui indique le responsable et le délai de chaque réparation.',
            ),
        },
        environment: {
            action: t(
                'Plan a workspace or lab',
                'Aménager un espace ou un laboratoire',
            ),
            description: t(
                'Layouts, equipment and installation',
                'Plans, équipements et installation',
            ),
            headline: t(
                'Spaces shaped around people.',
                'Des espaces pensés pour leurs utilisateurs.',
            ),
            example: t(
                'A reception desk ready for visitors',
                'Un accueil prêt pour les visiteurs',
            ),
            caption: t(
                'An example: test the height of a school reception desk with staff and families before deciding what to order.',
                'Par exemple, testez la hauteur d’un bureau d’accueil avec le personnel et les familles avant de décider quoi commander.',
            ),
        },
    };
    // A service can be unpublished or reordered while the carousel is open.
    const gallery =
        blocks?.find((b) => b.section === 'hero' && b.visible)?.media ?? [];
    const scenes = [
        {
            id: 'home',
            eyebrow: t('Design & engineering studio', 'Design et ingénierie'),
            headline: home[lang].title,
            summary: home[lang].summary,
            image: gallery[0]?.url || home.cover?.url || home.image,
            label: t('The studio', 'Le studio'),
            icon: home.icon || 'home',
        },
        ...services.map(({ id, published: p }, i) => ({
            id,
            eyebrow: p![lang].title,
            headline: paths[id].headline,
            summary: p![lang].summary,
            image: p!.cover?.url || p!.image,
            label: paths[id].action,
            icon: p!.icon || serviceIcons[i],
        })),
    ];
    if (gallery.length) {
        const base = scenes[0];
        scenes.splice(
            0,
            scenes.length,
            ...gallery.map((file, i) => ({
                ...base,
                id: i ? 'gallery-' + i : 'home',
                image: file.url,
            })),
        );
    }
    const style = gallery.length ? 'gallery' : (home.heroStyle ?? 'film');
    const slide =
        style === 'cover'
            ? 0
            : Math.max(
                  0,
                  scenes.findIndex((item) => item.id === scene),
              );
    const current = scenes[slide];
    const hero = useRef<HTMLElement>(null);
    const [playing, setPlaying] = useState(false);
    const [onScreen, setOnScreen] = useState(false);
    const [hoveringLink, setHoveringLink] = useState(false);
    const film = style === 'film' && slide === 0;
    const video = useRef<HTMLVideoElement>(null);
    const [blocked, setBlocked] = useState(false);
    const [failed, setFailed] = useState(false);
    const rotating =
        !film &&
        style !== 'cover' &&
        playing &&
        onScreen &&
        !hoveringLink &&
        !opened &&
        scenes.length > 1;
    const nextScene = scenes[(slide + 1) % scenes.length].id;
    const playLabel = film
        ? playing && !blocked
            ? t('Pause film', 'Mettre le film en pause')
            : t('Play film', 'Lire le film')
        : playing
          ? t('Pause slideshow', 'Mettre le diaporama en pause')
          : t('Play slideshow', 'Lancer le diaporama');
    useEffect(() => {
        setScene('home');
    }, [style]);
    useEffect(() => {
        const media = video.current;
        if (!media || !film || failed) return;
        let stop = false;
        if (!playing || !onScreen || opened || blocked) {
            media.pause();
            return;
        }
        media.muted = true;
        media.play().catch(() => {
            if (!stop) setBlocked(true);
        });
        return () => {
            stop = true;
            media.pause();
        };
    }, [film, failed, playing, onScreen, opened, blocked]);
    function choose(id: string) {
        setPlaying(false);
        setScene(id);
    }
    useEffect(() => {
        const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
        const draft = new URLSearchParams(window.location.search).has(
            'layout-preview',
        );
        const initial = () => setPlaying(!motion.matches && !draft);
        initial();
        motion.addEventListener('change', initial);
        let visible = false;
        const observe = () => setOnScreen(visible && !document.hidden);
        const observer = new IntersectionObserver(
            ([entry]) => {
                visible = entry.intersectionRatio >= 0.4;
                observe();
            },
            { threshold: [0, 0.4] },
        );
        if (hero.current) observer.observe(hero.current);
        document.addEventListener('visibilitychange', observe);
        return () => {
            observer.disconnect();
            document.removeEventListener('visibilitychange', observe);
            motion.removeEventListener('change', initial);
        };
    }, []);
    useEffect(() => {
        if (!rotating) return;
        const timer = window.setTimeout(() => setScene(nextScene), 8500);
        return () => window.clearTimeout(timer);
    }, [rotating, nextScene]);
    useEffect(() => {
        function hash() {
            // Keep shared links and existing CMS menus working after the homepage was shortened.
            if (location.hash === '#pricing' || location.hash === '#work') {
                const destination = new URL(
                    root + location.hash.slice(1) + '/',
                    location.origin,
                );
                const query = new URLSearchParams(location.search);
                for (const name of [
                    'locale',
                    'service',
                    'offers',
                    'category',
                ]) {
                    const value = query.get(name);
                    if (value && /^[A-Za-z0-9,_-]{1,700}$/.test(value))
                        destination.searchParams.set(name, value);
                }
                location.replace(destination);
                return;
            }
            if (location.hash === '#process') {
                location.replace('#services');
                return;
            }
            setFocus(
                location.hash.startsWith('#item-')
                    ? location.hash.slice(6)
                    : '',
            );
        }
        hash();
        window.addEventListener('hashchange', hash);
        return () => window.removeEventListener('hashchange', hash);
    }, [root]);
    useEffect(() => {
        if (opened && dialog.current && !dialog.current.open)
            dialog.current.showModal();
        if (!opened) dialog.current?.close();
    }, [opened]);
    function close() {
        if (location.hash.startsWith('#item-'))
            history.replaceState(null, '', location.pathname + location.search);
        setFocus('');
    }
    const [discipline, setDiscipline] = useState<string | null>(null);
    const selectedService =
        services.find((service) => service.id === discipline) ??
        (discipline === '' ? undefined : services[0]);
    const illustratedService = selectedService ?? services[0];
    const headline = current.headline;
    const heroText = headline.trim().split(/\s+/),
        finalWord = heroText.pop();

    const defaults = [
        'hero',
        'band',
        'story',
        'services',
        'tools',
        'journal',
    ] as const;
    function renderSection(section: PageBlock['section'], block?: PageBlock) {
        const attrs = {
            id: block?.anchor || section || undefined,
            'data-spacing': block?.spacing,
            'data-align': block?.align,
        };
        const marker = block?.[lang].marker || block?.en.marker;
        const title = block?.[lang].title || block?.en.title;
        switch (section) {
            case 'hero':
                return (
                    <section
                        {...attrs}
                        ref={hero}
                        className={
                            'fr-cover fr-scene-' +
                            slide +
                            (style === 'split' ? '' : ' fr-wide')
                        }
                        data-presentation={style}
                        style={
                            {
                                '--film-shade': (home.heroShade ?? 64) / 100,
                            } as React.CSSProperties
                        }
                        aria-label={t('Our studio', 'Le studio')}
                        data-rotating={rotating}
                        onFocusCapture={(event) => {
                            if (
                                !film &&
                                (event.target instanceof HTMLAnchorElement ||
                                    (event.target.matches(':focus-visible') &&
                                        !event.target.closest('.fr-play')))
                            )
                                setPlaying(false);
                        }}
                    >
                        {film ? (
                            <div aria-hidden="true" className="fr-film">
                                <img
                                    fetchPriority="high"
                                    alt=""
                                    src={slotUrl('site.film.home.poster')}
                                />
                                {!failed && (
                                    <video
                                        ref={video}
                                        aria-hidden="true"
                                        muted
                                        playsInline
                                        loop
                                        poster={slotUrl(
                                            'site.film.home.poster',
                                        )}
                                        preload="none"
                                        onError={() => setFailed(true)}
                                    >
                                        {[
                                            {
                                                url: slotUrl('site.film.home'),
                                                type: 'video/mp4',
                                            },
                                            ...(slot('site.film.home')
                                                ?.sources ?? []),
                                        ]
                                            .filter((source) => source.url)
                                            .map((source) => (
                                                <source
                                                    key={source.type}
                                                    src={source.url}
                                                    type={source.type}
                                                />
                                            ))}
                                    </video>
                                )}
                            </div>
                        ) : (
                            scenes.map(({ id, image }, index) => (
                                <div
                                    className={
                                        'fr-art art-' +
                                        (image.includes('/')
                                            ? 'media'
                                            : image) +
                                        (index === slide ? ' is-current' : '')
                                    }
                                    key={id}
                                    aria-hidden="true"
                                >
                                    <Pic
                                        name={image}
                                        priority={index === 0}
                                        alt=""
                                    />
                                </div>
                            ))
                        )}
                        <div className="fr-inner wrap">
                            <div
                                className="fr-lead"
                                aria-live={playing ? 'off' : 'polite'}
                                aria-atomic="true"
                            >
                                <p className="eyebrow">{current.eyebrow}</p>
                                <h1 key={current.id}>
                                    {heroText.join(' ')} <em>{finalWord}</em>
                                </h1>
                                <p className="fr-intro">{current.summary}</p>
                                <div
                                    className="fr-links"
                                    onPointerEnter={() => setHoveringLink(true)}
                                    onPointerLeave={() =>
                                        setHoveringLink(false)
                                    }
                                    onPointerCancel={() =>
                                        setHoveringLink(false)
                                    }
                                >
                                    <a
                                        className="btn"
                                        href={
                                            slide && !gallery.length
                                                ? brief(current.id)
                                                : root + 'contact/'
                                        }
                                    >
                                        {t(
                                            'Start a project',
                                            'Parler d’un projet',
                                        )}
                                    </a>
                                    <a
                                        className="fr-explore"
                                        href={
                                            slide && !gallery.length
                                                ? root +
                                                  'services/' +
                                                  current.id +
                                                  '/'
                                                : root + 'work/'
                                        }
                                    >
                                        {slide && !gallery.length
                                            ? t('Explore service', 'Le service')
                                            : t(
                                                  'Explore our work',
                                                  'Nos projets',
                                              )}
                                    </a>
                                </div>
                            </div>
                            <div
                                className="fr-controls"
                                hidden={
                                    style === 'cover' ||
                                    (!film && scenes.length < 2)
                                }
                            >
                                <div
                                    className="fr-pager"
                                    onKeyDown={(event) => {
                                        if (
                                            event.key !== 'ArrowLeft' &&
                                            event.key !== 'ArrowRight'
                                        )
                                            return;
                                        event.preventDefault();
                                        const rtl =
                                            document.documentElement.dir ===
                                            'rtl';
                                        const step =
                                            (event.key === 'ArrowRight') !== rtl
                                                ? 1
                                                : -1;
                                        const target =
                                            (slide + step + scenes.length) %
                                            scenes.length;
                                        choose(scenes[target].id);
                                        event.currentTarget
                                            .querySelectorAll('button')
                                            [target]?.focus();
                                    }}
                                >
                                    <span>
                                        {String(slide + 1).padStart(2, '0')}
                                    </span>
                                    {scenes.map(({ id, eyebrow: label }, i) => (
                                        <button
                                            type="button"
                                            key={id}
                                            title={label}
                                            aria-label={label}
                                            aria-pressed={slide === i}
                                            onClick={() => choose(id)}
                                        />
                                    ))}
                                    <span>
                                        {String(scenes.length).padStart(2, '0')}
                                    </span>
                                </div>
                                <div className="fr-switch">
                                    <span>
                                        <Glyph name={current.icon} size={17} />
                                        {current.label}
                                    </span>
                                    {(!film || !failed) && (
                                        <button
                                            type="button"
                                            className="fr-play"
                                            title={playLabel}
                                            aria-label={playLabel}
                                            onClick={() => {
                                                setPlaying(blocked || !playing);
                                                setBlocked(false);
                                            }}
                                        >
                                            {playing && !blocked ? (
                                                <Pause size={16} />
                                            ) : (
                                                <Play size={16} />
                                            )}
                                        </button>
                                    )}
                                    <button
                                        aria-label={t(
                                            'Previous view',
                                            'Vue précédente',
                                        )}
                                        onClick={() =>
                                            choose(
                                                scenes[
                                                    (slide +
                                                        scenes.length -
                                                        1) %
                                                        scenes.length
                                                ].id,
                                            )
                                        }
                                    >
                                        <ChevronLeft size={19} />
                                    </button>
                                    <button
                                        aria-label={t(
                                            'Next view',
                                            'Vue suivante',
                                        )}
                                        onClick={() => choose(nextScene)}
                                    >
                                        <ChevronRight size={19} />
                                    </button>
                                </div>
                            </div>
                        </div>
                    </section>
                );
            case 'band':
                return (
                    <nav
                        {...attrs}
                        className="fr-band"
                        aria-label={t('Service areas', 'Domaines')}
                    >
                        <div className="wrap">
                            {services.map(({ id, published }, i) => (
                                <a
                                    key={id}
                                    href={root + 'services/' + id + '/'}
                                >
                                    <Glyph
                                        name={
                                            published!.icon || serviceIcons[i]
                                        }
                                        size={34}
                                    />
                                    <span>
                                        <strong>{paths[id].action}</strong>
                                        <small>{paths[id].description}</small>
                                    </span>
                                    <ArrowUpRight
                                        size={18}
                                        className="fr-action"
                                    />
                                </a>
                            ))}
                        </div>
                    </nav>
                );
            case 'story':
                return (
                    <section {...attrs} className="wrap fr-story fr-section">
                        <div className="fr-statement">
                            <p className="eyebrow">{story[lang].title}</p>
                            <h2>{story[lang].summary}</h2>
                            {hasRichMarkup(story[lang].body) ? (
                                <div
                                    className="ew-prose"
                                    dangerouslySetInnerHTML={{
                                        __html: bodyHTML(story[lang].body),
                                    }}
                                />
                            ) : (
                                <div>
                                    {story[lang].body
                                        .split('\n\n')
                                        .map((p, i) => (
                                            <p key={i}>{p}</p>
                                        ))}
                                </div>
                            )}
                            <a className="text-link" href={root + 'about/'}>
                                {t('About Elcomware', 'À propos d’Elcomware')}
                            </a>
                        </div>
                        <figure>
                            <Pic
                                name={story.cover?.url || story.image}
                                alt={
                                    story.image === 'school'
                                        ? t(
                                              'School admissions desk concept',
                                              'Concept de bureau des admissions',
                                          )
                                        : ''
                                }
                            />
                            <figcaption>
                                <Glyph
                                    name={story.icon || 'building'}
                                    size={22}
                                />
                                <div>
                                    <strong>
                                        {t(
                                            'A school admissions desk',
                                            'Le bureau des admissions',
                                        )}
                                    </strong>
                                    {hasRichMarkup(home[lang].body) ? (
                                        <div
                                            className="ew-prose"
                                            dangerouslySetInnerHTML={{
                                                __html: bodyHTML(
                                                    home[lang].body,
                                                ),
                                            }}
                                        />
                                    ) : (
                                        <p>{home[lang].body}</p>
                                    )}
                                </div>
                            </figcaption>
                        </figure>
                    </section>
                );
            case 'services':
                return (
                    <section className="fr-tint" {...attrs}>
                        <div className="wrap fr-section">
                            <p className="eyebrow">
                                {marker || t('Our services', 'Nos services')}
                            </p>
                            <div className="fr-line">
                                <h2>
                                    {title ||
                                        t(
                                            'A single task or a full project',
                                            'Une intervention ou un projet complet',
                                        )}
                                </h2>
                                <div className="fr-more">
                                    <a
                                        className="text-link"
                                        href={root + 'services/'}
                                    >
                                        {t('All services', 'Tous nos services')}{' '}
                                        <MoveRight size={18} />
                                    </a>
                                    <a
                                        className="text-link"
                                        href={root + 'pricing/'}
                                    >
                                        {t(
                                            'Compare options',
                                            'Comparer les offres',
                                        )}{' '}
                                        <MoveRight size={18} />
                                    </a>
                                </div>
                            </div>
                            <p className="fr-choice">
                                {t(
                                    'Start with one service or combine them in a single brief. If you already have the tools, ask about installation or training.',
                                    'Choisissez une prestation ou combinez-en plusieurs. Si vous avez déjà les outils, parlons de leur installation ou de la formation de votre équipe.',
                                )}
                            </p>
                            <div className="fr-disciplines">
                                {illustratedService?.published && (
                                    <figure>
                                        <Pic
                                            key={illustratedService.id}
                                            name={
                                                illustratedService.published
                                                    .image
                                            }
                                        />
                                        <figcaption
                                            aria-live="polite"
                                            aria-atomic="true"
                                        >
                                            <Glyph
                                                name={
                                                    illustratedService.published
                                                        .icon || 'building'
                                                }
                                                size={22}
                                            />
                                            <div>
                                                <strong>
                                                    {
                                                        paths[
                                                            illustratedService
                                                                .id
                                                        ].example
                                                    }
                                                </strong>
                                                <p>
                                                    {
                                                        paths[
                                                            illustratedService
                                                                .id
                                                        ].caption
                                                    }
                                                </p>
                                            </div>
                                        </figcaption>
                                    </figure>
                                )}
                                <div>
                                    {services.map(({ id, published: p }, i) => {
                                        const catalog = offers.filter(
                                            (e) => e.published?.service === id,
                                        );
                                        const expanded =
                                            selectedService?.id === id;
                                        return (
                                            <article
                                                key={id}
                                                className={
                                                    expanded ? 'chosen' : ''
                                                }
                                            >
                                                <h3>
                                                    <button
                                                        aria-expanded={expanded}
                                                        aria-controls={
                                                            'fr-service-' + id
                                                        }
                                                        onClick={() =>
                                                            setDiscipline(
                                                                expanded
                                                                    ? ''
                                                                    : id,
                                                            )
                                                        }
                                                    >
                                                        <Glyph
                                                            name={
                                                                p!.icon ||
                                                                serviceIcons[i]
                                                            }
                                                            size={27}
                                                        />
                                                        {p![lang].title}
                                                        {expanded ? (
                                                            <Minus />
                                                        ) : (
                                                            <Plus />
                                                        )}
                                                    </button>
                                                </h3>
                                                <div
                                                    className="fr-explanation"
                                                    id={'fr-service-' + id}
                                                >
                                                    <p>{p![lang].summary}</p>
                                                    <ul className="fr-catalog">
                                                        {catalog.map(
                                                            ({
                                                                id: offerId,
                                                                published:
                                                                    offer,
                                                            }) => (
                                                                <li
                                                                    key={
                                                                        offerId
                                                                    }
                                                                >
                                                                    <a
                                                                        href={
                                                                            root +
                                                                            'services/' +
                                                                            id +
                                                                            '/#' +
                                                                            offerId
                                                                        }
                                                                    >
                                                                        <Glyph
                                                                            name={
                                                                                offer!
                                                                                    .icon ||
                                                                                'panels'
                                                                            }
                                                                            size={
                                                                                19
                                                                            }
                                                                        />
                                                                        {
                                                                            offer![
                                                                                lang
                                                                            ]
                                                                                .title
                                                                        }
                                                                        <ArrowUpRight
                                                                            size={
                                                                                17
                                                                            }
                                                                        />
                                                                    </a>
                                                                </li>
                                                            ),
                                                        )}
                                                    </ul>
                                                    <a
                                                        className="text-link"
                                                        href={
                                                            root +
                                                            'services/' +
                                                            id +
                                                            '/'
                                                        }
                                                    >
                                                        {t(
                                                            'Explore this service',
                                                            'Voir le service',
                                                        )}{' '}
                                                        <MoveRight size={18} />
                                                    </a>
                                                </div>
                                            </article>
                                        );
                                    })}
                                </div>
                            </div>
                        </div>
                    </section>
                );
            case 'tools':
                return (
                    <ToolShowcase
                        lang={lang}
                        attrs={attrs}
                        marker={marker}
                        title={title}
                    />
                );
            case 'journal':
                return (
                    !!notes.length && (
                        <section {...attrs}>
                            <div className="wrap fr-section">
                                <p className="eyebrow">
                                    {marker ||
                                        t(
                                            'Studio journal',
                                            'Journal du studio',
                                        )}
                                </p>
                                <div className="fr-line">
                                    <h2>
                                        {title ||
                                            t(
                                                'Try this with your team.',
                                                'À essayer en équipe.',
                                            )}
                                    </h2>
                                    <a
                                        href={root + 'insights/'}
                                        className="text-link"
                                    >
                                        {t('All articles', 'Tous les articles')}{' '}
                                        <MoveRight size={18} />
                                    </a>
                                </div>

                                <div
                                    className="fr-journal"
                                    style={
                                        {
                                            '--related': Math.max(
                                                1,
                                                notes.length - 1,
                                            ),
                                        } as React.CSSProperties
                                    }
                                >
                                    {notes.map(
                                        ({ id, published: p, updated }, i) => {
                                            const standard = entries.some(
                                                (entry) =>
                                                    entry.kind === 'article' &&
                                                    entry.id === id,
                                            );
                                            return (
                                                <a
                                                    key={id}
                                                    className={
                                                        i === 0
                                                            ? 'fr-article fr-feature'
                                                            : 'fr-article fr-brief'
                                                    }
                                                    href={
                                                        standard
                                                            ? root +
                                                              'insights/' +
                                                              id +
                                                              '/'
                                                            : '#item-' +
                                                              encodeURIComponent(
                                                                  id,
                                                              )
                                                    }
                                                >
                                                    <Pic
                                                        name={
                                                            p!.cover?.url ||
                                                            p!.image
                                                        }
                                                    />
                                                    <div>
                                                        <span className="fr-meta">
                                                            <Glyph
                                                                name={
                                                                    p!.icon ||
                                                                    'book'
                                                                }
                                                                size={17}
                                                            />
                                                            {i === 0 && (
                                                                <strong>
                                                                    {t(
                                                                        'Latest article',
                                                                        'À la une',
                                                                    )}
                                                                </strong>
                                                            )}
                                                            {Number.isFinite(
                                                                Date.parse(
                                                                    updated,
                                                                ),
                                                            ) && (
                                                                <time
                                                                    dateTime={
                                                                        updated
                                                                    }
                                                                    data-date={
                                                                        updated
                                                                    }
                                                                >
                                                                    {updated.slice(
                                                                        0,
                                                                        10,
                                                                    )}
                                                                </time>
                                                            )}
                                                        </span>
                                                        <h3>
                                                            {p![lang].title}
                                                        </h3>
                                                        {i === 0 && (
                                                            <p>
                                                                {
                                                                    p![lang]
                                                                        .summary
                                                                }
                                                            </p>
                                                        )}
                                                    </div>
                                                    <ArrowUpRight size={21} />
                                                </a>
                                            );
                                        },
                                    )}
                                    <a
                                        href={root + 'resources/'}
                                        className="fr-resources"
                                    >
                                        <Glyph name="folder" size={22} />
                                        {t(
                                            'Free templates & guides',
                                            'Modèles et guides gratuits',
                                        )}
                                        <MoveRight size={20} />
                                    </a>
                                </div>
                            </div>
                        </section>
                    )
                );
        }
    }
    const visible = blocks?.filter((block) => block.visible);
    return (
        <>
            {visible
                ? visible.map((block) =>
                      block.kind === 'built-in' ? (
                          <React.Fragment key={block.id}>
                              {renderSection(block.section, block)}
                          </React.Fragment>
                      ) : (
                          <Section key={block.id} block={block} lang={lang} />
                      ),
                  )
                : defaults.map((section) => (
                      <React.Fragment key={section}>
                          {renderSection(section)}
                      </React.Fragment>
                  ))}
            <dialog
                ref={dialog}
                onClose={close}
                className="fr-dialog"
                aria-labelledby="story-title"
            >
                {opened?.published && (
                    <>
                        <button
                            onClick={() => dialog.current?.close()}
                            aria-label={t('Close', 'Fermer')}
                        >
                            <X />
                        </button>
                        <Pic
                            name={
                                opened.published.cover?.url ||
                                opened.published.image
                            }
                        />
                        <div>
                            <p className="eyebrow">
                                {opened.kind === 'article'
                                    ? t('Studio journal', 'Journal du studio')
                                    : opened.kind === 'work'
                                      ? t(
                                            'Illustrative concept',
                                            'Concept illustratif',
                                        )
                                      : 'Elcomware'}
                            </p>
                            <h2 id="story-title">
                                {opened.published[lang].title}
                            </h2>
                            <p>
                                <b>{opened.published[lang].summary}</b>
                            </p>
                            {opened.kind === 'article' &&
                            hasRichMarkup(opened.published[lang].body) ? (
                                <div
                                    className="ew-prose article-body"
                                    dangerouslySetInnerHTML={{
                                        __html: bodyHTML(
                                            opened.published[lang].body,
                                        ),
                                    }}
                                />
                            ) : (
                                opened.published[lang].body
                                    .split('\n\n')
                                    .map((x, i) => <p key={i}>{x}</p>)
                            )}
                            <div className="fr-more">
                                <a
                                    className="btn"
                                    href={brief(opened.published.service)}
                                >
                                    {t(
                                        'Discuss a project',
                                        'Parler d’un projet',
                                    )}
                                </a>
                                {opened.kind === 'article' && (
                                    <a
                                        href={root + 'resources/'}
                                        className="text-link"
                                    >
                                        {t(
                                            'Free templates & guides',
                                            'Modèles et guides gratuits',
                                        )}
                                        <MoveRight size={18} />
                                    </a>
                                )}
                            </div>
                        </div>
                    </>
                )}
            </dialog>
        </>
    );
}

function Planner({ lang, content }: PageProps) {
    const t = (en: string, fr: string) => (lang === 'en' ? en : fr);
    const root = '/' + lang + '/';
    const brief = (service = 'unsure') => root + 'contact/?service=' + service;
    const { services, offers } = catalogue(content);
    const [priceGroup, setPriceGroup] = useState('');
    const [selected, setSelected] = useState<string[]>([]);
    const [estimate, setEstimate] = useState(false);
    const chosen = offers.filter((e) => selected.includes(e.id));
    const plan = plannerEstimate(chosen.map((entry) => entry.published?.price));
    const menu = services
        .map(({ id, published }, i) => ({
            name: published![lang].title,
            icon: published!.icon || serviceIcons[i],
            id,
            items: offers.filter((item) => item.published?.service === id),
        }))
        .filter((group) => group.items.length);
    const additional = offers.filter(
        (item) =>
            !services.some((service) => service.id === item.published?.service),
    );
    if (additional.length)
        menu.push({
            name: t('Other offers', 'Autres offres'),
            icon: 'grid',
            id: 'unsure',
            items: additional,
        });
    const activeGroup =
        menu.find((group) => group.id === priceGroup) ?? menu[0];
    const oneService =
        new Set(chosen.map((x) => x.published!.service)).size === 1;
    // Share selected catalogue IDs across refresh and language changes. The brief stays private.
    function rememberSelection(ids: string[], group: string) {
        const url = new URL(location.href);
        url.hash = 'pricing';
        url.searchParams.set('service', group);
        if (ids.length) url.searchParams.set('offers', ids.join(','));
        else url.searchParams.delete('offers');
        history.replaceState(history.state, '', url);
    }
    function toggle(id: string) {
        const next = chosen.filter((x) => x.id !== id).map((x) => x.id);
        if (!selected.includes(id)) next.push(id);
        if (!next.length) setEstimate(false);
        setSelected(next);
        rememberSelection(next, activeGroup.id);
    }

    useEffect(() => {
        const params = new URLSearchParams(location.search);
        const ids = (params.get('offers') ?? '')
            .split(',')
            .filter((id) => /^[A-Za-z0-9_-]{1,100}$/.test(id));
        setSelected(ids);
        setPriceGroup(params.get('service') ?? '');
    }, []);
    if (!offers.length)
        return (
            <section
                id="pricing"
                className="wrap fr-section"
                aria-labelledby="pricing-empty"
            >
                <h2 id="pricing-empty">
                    {t('No offers listed yet', 'Aucune offre en ligne')}
                </h2>
                <p>
                    {t(
                        'Explore what we do or tell us what you need.',
                        'Découvrez nos services ou parlez-nous de votre besoin.',
                    )}
                </p>
                <p>
                    <a className="btn" href={root + 'contact/'}>
                        {t('Discuss a project', 'Parler d’un projet')}
                        <MoveRight size={19} />
                    </a>{' '}
                    <a className="text-link" href={root + 'services/'}>
                        {t('Explore services', 'Voir les services')}
                    </a>
                </p>
            </section>
        );
    return (
        <section className="fr-tint" id="pricing">
            <div className="fr-section wrap">
                <div
                    className="fr-pricing-nav"
                    role="group"
                    aria-label={t('Compare services', 'Comparer les services')}
                >
                    {menu.map(({ id, name, icon, items }) => {
                        const count = items.filter((o) =>
                            selected.includes(o.id),
                        ).length;
                        return (
                            <button
                                key={id}
                                aria-pressed={activeGroup.id === id}
                                aria-controls={'fr-pricing-' + id}
                                onClick={() => {
                                    setPriceGroup(id);
                                    rememberSelection(
                                        chosen.map((item) => item.id),
                                        id,
                                    );
                                }}
                            >
                                <Glyph name={icon} size={21} />
                                <span>{name}</span>
                                {!!count && <b>{count}</b>}
                            </button>
                        );
                    })}
                </div>
                <div className="fr-cards">
                    {menu.map(({ id: groupId, items }) => (
                        <div
                            key={groupId}
                            className={
                                'fr-offers' +
                                (activeGroup.id === groupId
                                    ? ' is-current'
                                    : '')
                            }
                            id={'fr-pricing-' + groupId}
                        >
                            {items.map(({ id, published: p }) => {
                                const added = selected.includes(id);
                                const detail =
                                    offerDetailPath(lang, id, p![lang].title) ??
                                    (groupId === 'unsure'
                                        ? null
                                        : `${root}services/${groupId}/#${encodeURIComponent(id)}`);
                                return (
                                    <article
                                        key={id}
                                        className="fr-option"
                                        data-selected={added}
                                    >
                                        <Glyph
                                            name={p!.icon || 'panels'}
                                            size={30}
                                        />
                                        <h3>
                                            {!detail ? (
                                                p![lang].title
                                            ) : (
                                                <a href={detail}>
                                                    {p![lang].title}
                                                    <ArrowUpRight size={20} />
                                                    <span className="sr-only">
                                                        {' '}
                                                        {t(
                                                            'View details',
                                                            'Voir les détails',
                                                        )}
                                                    </span>
                                                </a>
                                            )}
                                        </h3>
                                        <p>{p![lang].summary}</p>
                                        <ul>
                                            {p![lang].body
                                                .split('\n')
                                                .filter(Boolean)
                                                .map((line, i) => (
                                                    <li key={i}>
                                                        <Check size={16} />
                                                        {line}
                                                    </li>
                                                ))}
                                        </ul>
                                        <button
                                            type="button"
                                            aria-pressed={added}
                                            onClick={() => toggle(id)}
                                        >
                                            {added ? (
                                                <Check size={19} />
                                            ) : (
                                                <Plus size={19} />
                                            )}
                                            <span>
                                                {added
                                                    ? t(
                                                          'Selected',
                                                          'Sélectionné',
                                                      )
                                                    : t(
                                                          'Add to brief',
                                                          'Ajouter à ma demande',
                                                      )}
                                            </span>
                                            <span className="sr-only">
                                                {' '}
                                                {p![lang].title}
                                            </span>
                                        </button>
                                    </article>
                                );
                            })}
                        </div>
                    ))}
                    <div
                        className={
                            'fr-summary' +
                            (chosen.length ? ' has-selection' : '')
                        }
                    >
                        {!!chosen.length && (
                            <div className="fr-selection">
                                {chosen.map(({ id, published: p }) => {
                                    const price = startingPrice(p?.price);
                                    return (
                                        <button
                                            key={id}
                                            type="button"
                                            onClick={() => toggle(id)}
                                            title={t('Remove', 'Retirer')}
                                        >
                                            <span className="sr-only">
                                                {t('Remove', 'Retirer')}{' '}
                                            </span>
                                            {p![lang].title}
                                            {estimate &&
                                                (price === null ? (
                                                    <span>
                                                        {t(
                                                            'Quote needed',
                                                            'Sur devis',
                                                        )}
                                                    </span>
                                                ) : (
                                                    <bdi data-money={price}>
                                                        {money(price)}
                                                    </bdi>
                                                ))}
                                            <X size={15} />
                                        </button>
                                    );
                                })}
                            </div>
                        )}
                        <div className="fr-line fr-total">
                            {!!chosen.length && (
                                <button
                                    className="fr-show-estimate"
                                    type="button"
                                    aria-expanded={estimate}
                                    aria-controls="fr-estimate"
                                    onClick={() => setEstimate(!estimate)}
                                >
                                    <ClipboardList size={20} />
                                    {estimate
                                        ? t(
                                              'Hide estimate',
                                              'Masquer l’estimation',
                                          )
                                        : t(
                                              'Show estimate',
                                              'Voir l’estimation',
                                          )}
                                </button>
                            )}
                            <div
                                role="status"
                                id="fr-estimate"
                                aria-atomic="true"
                            >
                                {chosen.length ? (
                                    estimate ? (
                                        plan === null ? (
                                            <span>
                                                {t(
                                                    'No total estimate is available for this selection.',
                                                    'Pas d’estimation totale pour cette sélection.',
                                                )}
                                            </span>
                                        ) : (
                                            <div>
                                                <span>
                                                    {t(
                                                        'Indicative total',
                                                        'Total indicatif',
                                                    )}
                                                </span>
                                                <strong data-money={plan}>
                                                    {money(plan)}
                                                </strong>
                                            </div>
                                        )
                                    ) : (
                                        <span className="sr-only">
                                            {t('Selected', 'Sélectionné')}{' '}
                                            {chosen.length}
                                        </span>
                                    )
                                ) : (
                                    t(
                                        'Need a different scope? Tell us what has to change.',
                                        'Un besoin différent ? Parlez-nous de vos priorités.',
                                    )
                                )}
                            </div>
                            <a
                                className="btn"
                                href={
                                    chosen.length
                                        ? brief(
                                              oneService
                                                  ? chosen[0].published!.service
                                                  : 'unsure',
                                          ) +
                                          '&offers=' +
                                          encodeURIComponent(
                                              chosen.map((x) => x.id).join(','),
                                          )
                                        : root + 'contact/'
                                }
                            >
                                {chosen.length
                                    ? t(
                                          'Prepare my brief',
                                          'Préparer ma demande',
                                      )
                                    : t(
                                          'Discuss a project',
                                          'Parler d’un projet',
                                      )}
                                <MoveRight size={19} />
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    );
}
