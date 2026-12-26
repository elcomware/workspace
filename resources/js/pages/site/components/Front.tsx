import type { CanvasView } from '../lib/canvas-bridge';
import { useT } from '@/lib/i18n';
import { Section } from './PageSection';
import { pageHref, type PageBlock } from '../lib/page-blocks';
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
    publicEditorialHref,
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
    if (['kit', 'console', 'atelier'].includes(name)) {
        const source = siteImage(name);
        if (!source) return null;
        return (
            <img
                src={source}
                width={name === 'atelier' ? 1942 : 2048}
                height={name === 'atelier' ? 809 : 2048}
                alt={alt}
                loading={priority ? 'eager' : 'lazy'}
                fetchPriority={priority ? 'high' : 'auto'}
            />
        );
    }
    const picture = siteImageSet(images.includes(name) ? name : 'studio', 1024);
    if (!picture.src) return null;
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
    storyUnavailable?: boolean;
    homeUnavailable?: boolean;
    lang: Lang;
    view?: 'home' | 'pricing';
    canvas?: CanvasView;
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

export function Front({
    blocks,
    lang,
    view = 'home',
    canvas,
    storyUnavailable,
    homeUnavailable,
}: FrontProps) {
    const content = useEntries();
    const { t } = useT();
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
        // The CMS sender can begin only after the native proof listener exists.
        window.parent.postMessage({ layoutReady: token }, location.origin);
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
                    {t(
                        'Showing the saved preview. Live updates will resume when connected.',
                    )}
                </div>
            )}
            {view === 'pricing' ? (
                <Planner lang={lang} content={content} />
            ) : homeUnavailable && !proof && !blocks ? (
                <div className="wrap fr-section">
                    <h1>{t('This page is no longer available.')}</h1>
                </div>
            ) : (
                <Home
                    blocks={blocks}
                    canvas={canvas}
                    storyUnavailable={storyUnavailable}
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
    canvas,
    storyUnavailable,
}: PageProps & Pick<FrontProps, 'blocks' | 'canvas' | 'storyUnavailable'>) {
    const { t } = useT();
    const root = '/' + lang + '/';
    const serviceLink = (id: string) =>
        publicEditorialHref(
            content.find(
                (entry) => entry.kind === 'service' && entry.id === id,
            ),
            lang,
        ) ?? root + 'services/' + id + '/';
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
    // A service can be unpublished or reordered while the carousel is open.
    const heroBlock = blocks?.find((b) => b.section === 'hero' && b.visible);
    const heroCopy = heroBlock?.[lang];
    const gallery = heroBlock?.media ?? [];
    const scenes = [
        {
            id: 'home',
            eyebrow:
                heroCopy?.marker ||
                heroBlock?.en.marker ||
                t('Design & engineering studio'),
            headline:
                heroCopy?.title || heroBlock?.en.title || home[lang].title,
            summary: heroCopy?.text || heroBlock?.en.text || home[lang].summary,
            image: gallery[0]?.url || home.cover?.url || home.image,
            label: t('The studio'),
            icon: home.icon || 'home',
        },
        ...services.map(({ id, published: p }, i) => ({
            id,
            eyebrow: p![lang].title,
            headline: p![lang].promotionHeadline || p![lang].title,
            summary: p![lang].summary,
            image: p!.cover?.url || p!.image,
            label: p![lang].promotionAction || p![lang].title,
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
    const filmPoster = slotUrl('site.film.home.poster');
    const filmSource = slotUrl('site.film.home');
    const film =
        style === 'film' &&
        slide === 0 &&
        Boolean(
            filmSource ||
            slot('site.film.home')?.sources.some((source) => source.url),
        );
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
            ? t('Pause film')
            : t('Play film')
        : playing
          ? t('Pause slideshow')
          : t('Play slideshow');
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
            'data-editor-block': canvas ? block?.id : undefined,
            'data-editor-selected':
                (canvas && block?.id === canvas.selected) || undefined,
            tabIndex: canvas ? 0 : undefined,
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
                        aria-label={t('Our studio')}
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
                                {filmPoster && (
                                    <img
                                        fetchPriority="high"
                                        alt=""
                                        src={filmPoster}
                                    />
                                )}
                                {!failed && (
                                    <video
                                        ref={video}
                                        aria-hidden="true"
                                        muted
                                        playsInline
                                        loop
                                        poster={filmPoster || undefined}
                                        preload="none"
                                        onError={() => setFailed(true)}
                                    >
                                        {[
                                            {
                                                url: filmSource,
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
                                                : (heroBlock &&
                                                      pageHref(
                                                          heroBlock.href,
                                                          lang,
                                                      )) ||
                                                  root + 'contact/'
                                        }
                                    >
                                        {slide && !gallery.length
                                            ? t('Start a project')
                                            : heroCopy?.action ||
                                              heroBlock?.en.action ||
                                              t('Start a project')}
                                    </a>
                                    <a
                                        className="fr-explore"
                                        href={
                                            slide && !gallery.length
                                                ? serviceLink(current.id)
                                                : root + 'work/'
                                        }
                                    >
                                        {slide && !gallery.length
                                            ? t('Explore service')
                                            : t('Explore our work')}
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
                                        aria-label={t('Previous view')}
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
                                        aria-label={t('Next view')}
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
                        aria-label={t('Service areas')}
                    >
                        <div className="wrap">
                            {services.map(({ id, published }, i) => (
                                <a key={id} href={serviceLink(id)}>
                                    <Glyph
                                        name={
                                            published!.icon || serviceIcons[i]
                                        }
                                        size={34}
                                    />
                                    <span>
                                        <strong>
                                            {published![lang].promotionAction ||
                                                published![lang].title}
                                        </strong>
                                        <small>
                                            {published![lang]
                                                .promotionDescription ||
                                                published![lang].summary}
                                        </small>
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
                if (
                    storyUnavailable &&
                    !content.some(
                        (entry) =>
                            entry.kind === 'story' &&
                            entry.published?.[lang].title.trim(),
                    )
                )
                    return null;
                return (
                    <section {...attrs} className="wrap fr-story fr-section">
                        <div className="fr-statement">
                            <p className="eyebrow">
                                {marker || story[lang].title}
                            </p>
                            <h2>{title || story[lang].summary}</h2>
                            {hasRichMarkup(
                                block?.[lang].text ||
                                    block?.en.text ||
                                    story[lang].body,
                            ) ? (
                                <div
                                    className="ew-prose"
                                    dangerouslySetInnerHTML={{
                                        __html: bodyHTML(
                                            block?.[lang].text ||
                                                block?.en.text ||
                                                story[lang].body,
                                        ),
                                    }}
                                />
                            ) : (
                                <div>
                                    {(
                                        block?.[lang].text ||
                                        block?.en.text ||
                                        story[lang].body
                                    )
                                        .split('\n\n')
                                        .map((p, i) => (
                                            <p key={i}>{p}</p>
                                        ))}
                                </div>
                            )}
                            <a
                                className="text-link"
                                href={
                                    (block && pageHref(block.href, lang)) ||
                                    root + 'about/'
                                }
                            >
                                {block?.[lang].action ||
                                    block?.en.action ||
                                    t('About Elcomware')}
                            </a>
                        </div>
                        <figure>
                            <Pic
                                name={story.cover?.url || story.image}
                                alt={
                                    story.image === 'school'
                                        ? t('School admissions desk concept')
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
                                        {t('A school admissions desk')}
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
                                {marker || t('Our services')}
                            </p>
                            <div className="fr-line">
                                <h2>
                                    {title ||
                                        t('A single task or a full project')}
                                </h2>
                                <div className="fr-more">
                                    <a
                                        className="text-link"
                                        href={root + 'services/'}
                                    >
                                        {t('All services')}{' '}
                                        <MoveRight size={18} />
                                    </a>
                                    <a
                                        className="text-link"
                                        href={root + 'pricing/'}
                                    >
                                        {t('Compare options')}{' '}
                                        <MoveRight size={18} />
                                    </a>
                                </div>
                            </div>
                            <p className="fr-choice">
                                {t(
                                    'Start with one service or combine them in a single brief. If you already have the tools, ask about installation or training.',
                                )}
                            </p>
                            <div className="fr-disciplines">
                                {illustratedService?.published && (
                                    <figure>
                                        <Pic
                                            key={illustratedService.id}
                                            name={
                                                illustratedService.published
                                                    .cover?.url ||
                                                illustratedService.published
                                                    .image
                                            }
                                        />
                                        {(illustratedService.published[lang]
                                            .promotionExample ||
                                            illustratedService.published[lang]
                                                .promotionCaption) && (
                                            <figcaption
                                                aria-live="polite"
                                                aria-atomic="true"
                                            >
                                                <Glyph
                                                    name={
                                                        illustratedService
                                                            .published.icon ||
                                                        'building'
                                                    }
                                                    size={22}
                                                />
                                                <div>
                                                    {illustratedService
                                                        .published[lang]
                                                        .promotionExample && (
                                                        <strong>
                                                            {
                                                                illustratedService
                                                                    .published[
                                                                    lang
                                                                ]
                                                                    .promotionExample
                                                            }
                                                        </strong>
                                                    )}
                                                    {illustratedService
                                                        .published[lang]
                                                        .promotionCaption && (
                                                        <p>
                                                            {
                                                                illustratedService
                                                                    .published[
                                                                    lang
                                                                ]
                                                                    .promotionCaption
                                                            }
                                                        </p>
                                                    )}
                                                </div>
                                            </figcaption>
                                        )}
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
                                                                            serviceLink(
                                                                                id,
                                                                            ) +
                                                                            '#' +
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
                                                        href={serviceLink(id)}
                                                    >
                                                        {t(
                                                            'Explore this service',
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
                                    {marker || t('Studio journal')}
                                </p>
                                <div className="fr-line">
                                    <h2>
                                        {title || t('Try this with your team.')}
                                    </h2>
                                    <a
                                        href={root + 'insights/'}
                                        className="text-link"
                                    >
                                        {t('All articles')}{' '}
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
                                    {notes.map((entry, i) => {
                                        const {
                                            id,
                                            published: p,
                                            updated,
                                        } = entry;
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
                                                    publicEditorialHref(
                                                        entry,
                                                        lang,
                                                    ) ??
                                                    (standard &&
                                                    entry.paths == null
                                                        ? root +
                                                          'insights/' +
                                                          id +
                                                          '/'
                                                        : '#item-' +
                                                          encodeURIComponent(
                                                              id,
                                                          ))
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
                                                                )}
                                                            </strong>
                                                        )}
                                                        {Number.isFinite(
                                                            Date.parse(updated),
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
                                                    <h3>{p![lang].title}</h3>
                                                    {i === 0 && (
                                                        <p>
                                                            {p![lang].summary}
                                                        </p>
                                                    )}
                                                </div>
                                                <ArrowUpRight size={21} />
                                            </a>
                                        );
                                    })}
                                    <a
                                        href={root + 'resources/'}
                                        className="fr-resources"
                                    >
                                        <Glyph name="folder" size={22} />
                                        {t('Free templates & guides')}
                                        <MoveRight size={20} />
                                    </a>
                                </div>
                            </div>
                        </section>
                    )
                );
        }
    }
    const visible = blocks?.filter(
        (block) =>
            block.visible && (!canvas?.focus || block.id === canvas.selected),
    );
    return (
        <>
            {visible
                ? visible.map((block) =>
                      block.kind === 'built-in' ? (
                          <React.Fragment key={block.id}>
                              {renderSection(block.section, block)}
                          </React.Fragment>
                      ) : (
                          <Section
                              key={block.id}
                              block={block}
                              lang={lang}
                              canvas={canvas}
                          />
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
                            aria-label={t('Close')}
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
                                    ? t('Studio journal')
                                    : opened.kind === 'work'
                                      ? t('Illustrative concept')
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
                                    {t('Discuss a project')}
                                </a>
                                {opened.kind === 'article' && (
                                    <a
                                        href={root + 'resources/'}
                                        className="text-link"
                                    >
                                        {t('Free templates & guides')}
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
    const { t } = useT();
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
            name: t('Other offers'),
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
                <h2 id="pricing-empty">{t('No offers listed yet')}</h2>
                <p>{t('Explore what we do or tell us what you need.')}</p>
                <p>
                    <a className="btn" href={root + 'contact/'}>
                        {t('Discuss a project')}
                        <MoveRight size={19} />
                    </a>{' '}
                    <a className="text-link" href={root + 'services/'}>
                        {t('Explore services')}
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
                    aria-label={t('Compare services')}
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
                                                        {t('View details')}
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
                                                    ? t('Selected')
                                                    : t('Add to brief')}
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
                                            title={t('Remove')}
                                        >
                                            <span className="sr-only">
                                                {t('Remove')}{' '}
                                            </span>
                                            {p![lang].title}
                                            {estimate &&
                                                (price === null ? (
                                                    <span>
                                                        {t('Quote needed')}
                                                    </span>
                                                ) : (
                                                    <bdi data-money={price}>
                                                        {money(price, lang)}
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
                                        ? t('Hide estimate')
                                        : t('Show estimate')}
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
                                                )}
                                            </span>
                                        ) : (
                                            <div>
                                                <span>
                                                    {t('Indicative total')}
                                                </span>
                                                <strong data-money={plan}>
                                                    {money(plan, lang)}
                                                </strong>
                                            </div>
                                        )
                                    ) : (
                                        <span className="sr-only">
                                            {t('Selected')} {chosen.length}
                                        </span>
                                    )
                                ) : (
                                    t(
                                        'Need a different scope? Tell us what has to change.',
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
                                    ? t('Prepare my brief')
                                    : t('Discuss a project')}
                                <MoveRight size={19} />
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    );
}
