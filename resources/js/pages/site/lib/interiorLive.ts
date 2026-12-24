import {
    bodyHTML,
    hasRichMarkup,
} from '@/components/design-system/documentMarkup';
import { icons } from './icons';
import { startingPrice } from './planner-estimate';
import type { PublicEntry } from './model';
import type { PublicEntry as Entry } from './model';
import {
    offerDetailPath,
    type Content,
    type Lang,
    type Service,
} from './model';
import { siteImage, slotImg } from '@/lib/media-slots';

type Live = PublicEntry & { published: Content };
const photoNames = new Set([
    'studio',
    'identity',
    'technology',
    'environment',
    'school',
]);
const studioPhotos = new Set(['kit', 'console', 'atelier']);
function applyIcon(element: Element, name: string | undefined) {
    const d = name && Object.hasOwn(icons, name) ? icons[name] : icons.layers;
    const target = element.querySelector('[data-glyph] path');
    if (target && target.getAttribute('d') !== d) target.setAttribute('d', d);
}

function setOfferPrice(card: HTMLElement, value: unknown) {
    const amount = startingPrice(value);
    const display = card.querySelector<HTMLElement>('[data-offer-amount]')!;
    card.querySelector<HTMLElement>('[data-amount-label]')!.hidden =
        amount === null;
    card.querySelector<HTMLElement>('[data-quote-label]')!.hidden =
        amount !== null;
    display.hidden = amount === null;
    if (amount === null) {
        delete display.dataset.money;
        display.textContent = '';
    } else if (display.dataset.money !== String(amount)) {
        display.dataset.money = String(amount);
        display.textContent =
            new Intl.NumberFormat('fr-FR').format(amount) + ' FCFA';
    }
}

function setRows(container: HTMLElement, lines: string[]) {
    const children = container.querySelectorAll('li');
    const template = children[0];
    const rows = lines.map((line, i) => {
        const child =
            children[i] ??
            template?.cloneNode(true) ??
            document.createElement('li');
        child.textContent = line;
        return child;
    });
    container.replaceChildren(...rows);
}

const normalise = (value: string) =>
    value
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');
const paragraphs = (value: string) =>
    value
        .trim()
        .split(/\n\s*\n/)
        .map((x) => x.trim())
        .filter(Boolean);
const splitParagraphs = (value: string) =>
    paragraphs(value.replace(/\r\n?/g, '\n'));

function photo(root: Element, name: string) {
    const img = root.querySelector('img');
    if (!img) return;
    if (studioPhotos.has(name)) {
        const path = siteImage(name);
        if (img.getAttribute('src') !== path) {
            img.removeAttribute('srcset');
            img.src = path;
        }
        return;
    }
    if (!photoNames.has(name)) return;
    const src = (w: number) => siteImage(name, w);
    if (img.getAttribute('src') === src(1024)) return;
    img.srcset = slotImg('site.image.' + name).srcSet ?? '';
    img.src = src(1024);
}
function stamp(node: Element, updated: string) {
    const time = node.querySelector<HTMLTimeElement>('time[data-date]');
    if (
        time &&
        Number.isFinite(Date.parse(updated)) &&
        time.dateTime !== updated
    ) {
        time.dateTime = updated;
        time.dataset.date = updated;
    }
}

function count(node: Element, total: number) {
    const text = node.querySelector<HTMLElement>('[data-total]')!;
    text.textContent = text.dataset.label + ' · ' + total;
}

function bindWork(node: HTMLElement) {
    const buttons = [
        ...node.querySelectorAll<HTMLButtonElement>('[data-filter]'),
    ];
    function apply(requested: string | null) {
        const chosen =
            buttons.find((btn) => btn.dataset.filter === requested)?.dataset
                .filter ?? 'all';
        const url = new URL(location.href);
        if (chosen === 'all') url.searchParams.delete('service');
        else url.searchParams.set('service', chosen);
        if (url.href !== location.href)
            history.replaceState(history.state, '', url);
        buttons.forEach((btn) =>
            btn.setAttribute(
                'aria-pressed',
                String(btn.dataset.filter === chosen),
            ),
        );
        let total = 0;
        for (const item of node.querySelectorAll<HTMLAnchorElement>(
            '[data-project]',
        )) {
            item.hidden = chosen !== 'all' && item.dataset.service !== chosen;
            if (!item.hidden) total++;
            if (!item.hash)
                item.setAttribute(
                    'href',
                    item.pathname +
                        (chosen === 'all' ? '' : '?service=' + chosen),
                );
        }
        node.classList.toggle('single-match', total === 1);
        node.querySelector<HTMLElement>('[data-work-empty]')!.hidden =
            total > 0;
        count(node, total);
    }
    buttons.forEach((btn) =>
        btn.addEventListener('click', () => apply(btn.dataset.filter ?? null)),
    );
    node.querySelector<HTMLElement>('.filters')!.hidden = false;
    return () => apply(new URLSearchParams(location.search).get('service'));
}

function bindSearch(node: HTMLElement) {
    const input = node.querySelector<HTMLInputElement>('input[type="search"]')!;
    const empty = node.querySelector<HTMLElement>('[data-empty]')!;
    const update = () => {
        const words = normalise(input.value.trim()).split(/\s+/);
        let total = 0;
        for (const item of node.querySelectorAll<HTMLElement>(
            '[data-article]',
        )) {
            const text = normalise(item.textContent + ' ' + item.dataset.body);
            item.hidden = !words.every((word) => text.includes(word));
            if (!item.hidden) total++;
        }
        empty.hidden = total > 0;
        count(node, total);
    };
    node.querySelector<HTMLElement>('.search-tools')!.hidden = false;
    input.addEventListener('input', update);
    empty.querySelector('button')!.addEventListener('click', () => {
        input.value = '';
        update();
        input.focus();
    });
    window.addEventListener('pageshow', update);
    return update;
}

// Clone a rendered section to keep Astro's scoped typography, including on newly added paragraphs.
const templates = new WeakMap<HTMLElement, HTMLElement>();
function renderSections(story: HTMLElement, body: string) {
    if (story.dataset.rendered === body) return;
    const template = templates.get(story) ?? story.querySelector('section')!;
    if (template && !templates.has(story))
        templates.set(story, template.cloneNode(true) as HTMLElement);
    if (hasRichMarkup(body)) {
        const prose = document.createElement('div');
        prose.className = 'ew-prose article-body';
        // The parser reconstructs an allow-listed tree with escaped text and checked URLs.
        prose.innerHTML = bodyHTML(body);
        story.replaceChildren(prose);
        story.hidden = false;
        story.dataset.rendered = body;
        return;
    }
    if (!body.trim()) {
        story.hidden = true;
        story.dataset.rendered = '';
        return;
    }
    story.hidden = false;
    story.replaceChildren(
        ...splitParagraphs(body).map((part, i) => {
            const el = template.cloneNode(true) as HTMLElement;
            el.querySelector('.ordinal')!.textContent = String(i + 1).padStart(
                2,
                '0',
            );
            const lines = part.split('\n');
            const title = el.querySelector('h2')!;
            title.hidden = lines.length === 1;
            title.textContent = lines.length > 1 ? lines.shift()! : '';
            el.querySelector('p')!.textContent = lines.join(' ');
            return el;
        }),
    );
    story.dataset.rendered = body;
}

// A direct link is a request for that offer. Ordinary visits leave all details closed.
// Clear a manually closed fragment so that the same menu link can open it again.
function bindOffers(list: HTMLElement) {
    const target = () =>
        [
            ...list.querySelectorAll<HTMLDetailsElement>(
                'details[data-package]',
            ),
        ].find((card) => '#' + encodeURIComponent(card.id) === location.hash);
    function navigate() {
        const offer = target();
        for (const card of list.querySelectorAll<HTMLDetailsElement>(
            'details[data-package]',
        )) {
            card.open = card === offer;
        }
        if (!offer) return;
        offer.querySelector('summary')?.focus({ preventScroll: true });
        offer.scrollIntoView({ block: 'start', behavior: 'instant' });
    }
    list.addEventListener(
        'toggle',
        (e) => {
            if (
                !(e.target instanceof HTMLDetailsElement) ||
                e.target.open ||
                e.target !== target()
            )
                return;
            history.replaceState(
                history.state,
                '',
                location.pathname + location.search,
            );
        },
        true,
    );
    window.addEventListener('hashchange', navigate);
    if (location.hash) navigate();
    // The URL can also point at an offer added in the CMS after the static build.
    return (created: boolean) => {
        if (created && target()) navigate();
    };
}

export function initInterior(root: HTMLElement, entries: Entry[]) {
    if (root.dataset.bound) return;
    root.dataset.bound = 'true';
    const path = root.dataset.interior!;
    if (['products', 'privacy'].includes(path)) return;
    const lang: Lang = location.pathname.startsWith('/fr/') ? 'fr' : 'en';
    const topics = JSON.parse(root.dataset.topics!) as Record<
        Service | 'website',
        string
    >;
    const concept = root.dataset.concept!;
    const home = '/' + lang + '/';
    const portfolio = root.querySelector<HTMLElement>('[data-work-index]');
    const library = root.querySelector<HTMLElement>('[data-insights]');
    const apply = portfolio
        ? bindWork(portfolio)
        : library
          ? bindSearch(library)
          : () => {};
    const article = root.querySelector<HTMLElement>('[data-detail]');
    const intro = article?.querySelector<HTMLElement>('header.paired');
    const list = root.querySelector<HTMLElement>('[data-list]');
    const packList = article?.querySelector<HTMLElement>('[data-packages]');
    const sample = packList
        ?.querySelector<HTMLElement>('[data-package]')
        ?.cloneNode(true) as HTMLElement | undefined;
    const showNewOffer = packList ? bindOffers(packList) : undefined;
    const template = list
        ?.querySelector<HTMLAnchorElement>('[data-entry]')
        ?.cloneNode(true) as HTMLAnchorElement | undefined;
    const originals = new Map(
        [...root.querySelectorAll<HTMLAnchorElement>('[data-entry]')].map(
            (el) => [el.dataset.entry!, el],
        ),
    );
    const back = root.querySelector<HTMLAnchorElement>('[data-return-work]');
    const filter = new URLSearchParams(location.search).get('service');
    if (back && filter && filter === back.dataset.returnWork)
        back.search = '?service=' + filter;
    apply();

    // Built-in pages keep canonical routes. New CMS records open on the homepage.
    const routes = JSON.parse(root.dataset.routes!) as Record<string, string>;
    const link = (item: Live) =>
        Object.hasOwn(routes, item.id)
            ? routes[item.id]
            : home + '#item-' + encodeURIComponent(item.id);

    function refreshIndex(items: Live[]) {
        if (!list || !template) return;
        const matching = items.filter(
            (item) => item.kind === list.dataset.list,
        );
        if (list.dataset.list === 'article')
            matching.sort(
                (a, b) =>
                    (Date.parse(b.updated) || 0) - (Date.parse(a.updated) || 0),
            );
        const cards = new Map(
            [...list.querySelectorAll<HTMLAnchorElement>('[data-entry]')].map(
                (el) => [el.dataset.entry!, el],
            ),
        );
        const keep = new Set(matching.map((item) => item.id));
        cards.forEach((el, id) => {
            if (!keep.has(id)) el.remove();
        });
        let position = list.querySelector('[data-entry], [data-empty]');
        for (const item of matching) {
            const { id, kind, published } = item;
            const copy = published[lang];
            const card =
                cards.get(id) ??
                originals.get(id) ??
                (template.cloneNode(true) as HTMLAnchorElement);
            card.dataset.entry = id;
            card.setAttribute('href', link(item));
            card.querySelector('h2')!.textContent = copy.title;
            card.querySelector('h2 + p')!.textContent = copy.summary;
            applyIcon(card, published.icon);
            const label = card.querySelector('[data-label-topic]');
            if (kind === 'work') {
                card.dataset.project = id;
                card.dataset.service =
                    published.category ??
                    (id === 'library' ? 'website' : published.service);
                if (label)
                    label.textContent =
                        topics[card.dataset.service as keyof typeof topics];
            } else if (kind === 'article') {
                if (label) label.textContent = topics[published.service];
                stamp(card, item.updated);
                card.dataset.article = id;
                card.dataset.body = copy.body;
            }
            photo(card, published.image);
            if (card !== position) list.insertBefore(card, position);
            position = card.nextElementSibling;
        }
        apply();
    }

    function refreshDetail(items: Live[]) {
        if (!article || !intro) return;
        const current = items.find(
            (item) => item.id === article.dataset.detail,
        );
        const unavailable =
            root.querySelector<HTMLElement>('[data-unavailable]')!;
        unavailable.hidden = !!current;
        article.hidden = !current;
        const copy = current?.published[lang];
        // Read the rendered heading so live copy and locale translations reach the tab title.
        const heading = current
            ? intro.querySelector('h1')!
            : unavailable.querySelector('h2')!;
        requestAnimationFrame(() => {
            document.title = heading.textContent + ' · Elcomware';
        });
        const description = document.querySelector<HTMLMetaElement>(
            'meta[name="description"]',
        );
        if (description) description.content = copy?.summary ?? '';
        if (!current || !copy) return;
        const { service, image } = current.published;
        intro.querySelector('h1')!.textContent = copy.title;
        intro.querySelector('.summary')!.textContent = copy.summary;
        photo(intro, image);
        applyIcon(intro, current.published.icon);
        const label = intro.querySelector('[data-label-topic]');
        if (label && current.kind === 'work')
            label.textContent =
                topics[
                    current.published.category ??
                        (current.id === 'library' ? 'website' : service)
                ];
        const brief = article.querySelector<HTMLAnchorElement>(
            '[data-contact-action]',
        );
        if (brief)
            brief.setAttribute('href', home + 'contact/?service=' + service);
        const story = article.querySelector<HTMLElement>('.story');
        if (story) {
            stamp(intro, current.updated);
            if (label) label.textContent = topics[service];
            renderSections(story, copy.body);
        } else {
            const parts = splitParagraphs(copy.body);
            const bullets = parts.findIndex((part) => part.startsWith('- '));
            const scope = article.querySelector<HTMLElement>('[data-scope]');
            if (scope) {
                scope.closest('section')!.hidden = bullets === -1;
                if (bullets >= 0)
                    setRows(
                        scope,
                        parts
                            .splice(bullets, 1)[0]
                            .split('\n')
                            .map((line) => line.replace(/^-\s+/, '').trim())
                            .filter(Boolean),
                    );
            }
            const fields = article.querySelectorAll<HTMLElement>('[data-part]');
            fields.forEach((field) => {
                const i = Number(field.dataset.part);
                const value =
                    i === fields.length - 1
                        ? parts.slice(i).join('\n\n')
                        : parts[i];
                field.closest('section')!.hidden = !value;
                field.textContent = value ?? '';
            });
        }
        const example = article.querySelector<HTMLElement>('[data-example]');
        if (example && packList && sample) {
            const offers = items.filter(
                (item) =>
                    item.kind === 'offer' && item.published.service === service,
            );
            example.hidden = !offers.length;
            const quick = article.querySelector<HTMLElement>('[data-options]');
            if (quick) quick.hidden = !offers.length;
            const cards = new Map(
                [
                    ...packList.querySelectorAll<HTMLElement>('[data-package]'),
                ].map((el) => [el.id, el]),
            );
            const present = new Set(offers.map((offer) => offer.id));
            cards.forEach((card, id) => {
                if (!present.has(id)) card.remove();
            });
            let linkedOfferAdded = false;
            offers.forEach((offer, i) => {
                if (
                    !cards.has(offer.id) &&
                    location.hash === '#' + encodeURIComponent(offer.id)
                )
                    linkedOfferAdded = true;
                const card =
                    cards.get(offer.id) ??
                    (sample.cloneNode(true) as HTMLElement);
                card.id = offer.id;
                const copy = offer.published[lang];
                applyIcon(card, offer.published.icon);
                card.querySelector('h3')!.textContent = copy.title;
                setOfferPrice(card, offer.published.price);
                card.querySelector('[data-offer-summary]')!.textContent =
                    copy.summary;
                const scope = card.querySelector<HTMLElement>('.offer-scope')!;
                const inclusions =
                    card.querySelector<HTMLDetailsElement>('.inclusions')!;
                const hadScope = !scope.hidden;
                let hasScope = false;
                for (const field of scope.querySelectorAll<HTMLElement>(
                    '[data-scope-field]',
                )) {
                    const key = field.dataset.scopeField as
                        | 'before'
                        | 'deliverables'
                        | 'after';
                    const value = copy[key]?.trim() ?? '';
                    field.hidden = !value;
                    field.querySelector('dd')!.textContent = value;
                    if (value) hasScope = true;
                }
                scope.hidden = !hasScope;
                inclusions.hidden = !copy.body.trim();
                if (!cards.has(offer.id) || hasScope !== hadScope)
                    inclusions.open = !hasScope;
                setRows(
                    card.querySelector<HTMLElement>('[data-inclusions]')!,
                    copy.body
                        .split('\n')
                        .map((x) => x.trim())
                        .filter(Boolean),
                );
                const detail = card.querySelector<HTMLAnchorElement>(
                    '[data-offer-detail]',
                );
                if (detail) {
                    const href = offerDetailPath(lang, offer.id, copy.title);
                    detail.hidden = !href;
                    if (href) detail.href = href;
                    else detail.removeAttribute('href');
                }
                card.querySelector<HTMLAnchorElement>('.btn')!.setAttribute(
                    'href',
                    home +
                        'contact/?service=' +
                        service +
                        '&offers=' +
                        encodeURIComponent(offer.id),
                );
                if (packList.children[i] !== card)
                    packList.insertBefore(card, packList.children[i] ?? null);
            });
            showNewOffer?.(linkedOfferAdded);
        }
        article
            .querySelectorAll<HTMLAnchorElement>('[data-related]')
            .forEach((a) => {
                const matches = items.filter(
                    (item) =>
                        item.kind === a.dataset.related &&
                        item.published.service === service,
                );
                const other =
                    matches.find((item) => item.id === 'ngo') ?? matches[0];
                a.hidden = !other;
                if (!other) return;
                a.setAttribute('href', link(other));
                applyIcon(a, other.published.icon);
                a.querySelector('.go')!.textContent =
                    other.published[lang].title;
            });
    }

    function render(items: Live[]) {
        refreshIndex(items);
        refreshDetail(items);
        const story = root.querySelector<HTMLElement>('[data-story]');
        if (story) {
            const current = items.find(
                (item) => item.kind === 'story',
            )?.published;
            story.hidden = !current;
            if (current) {
                applyIcon(story, current.icon);
                story.querySelector('h2')!.textContent = current[lang].title;
                story.querySelector('p')!.textContent = current[lang].summary;
                const body = current[lang].body;
                const rich = hasRichMarkup(body);
                const copy = document.createElement(rich ? 'div' : 'p');
                copy.className = rich ? 'copy ew-prose' : 'copy';
                if (rich) copy.innerHTML = bodyHTML(body);
                else copy.textContent = body;
                story.querySelector('.copy')!.replaceWith(copy);
                photo(story, current.image);
            }
        }
        for (const a of root.querySelectorAll<HTMLElement>(
            '[data-sector-work]',
        )) {
            const project = items.find(
                (item) =>
                    item.kind === 'work' && item.id === a.dataset.sectorWork,
            );
            a.hidden = !project;
            if (project)
                a.textContent = project.published[lang].title + ' · ' + concept;
        }
    }

    // Laravel ships the published catalogue with the page; apply it once.
    render(entries.filter((item): item is Live => !!item.published));
}
