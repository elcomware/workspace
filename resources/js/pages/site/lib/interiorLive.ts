import {
    bodyHTML,
    hasRichMarkup,
} from '@/components/design-system/documentMarkup';
import { icons } from './icons';
import type { Content, Lang, PublicEntry } from './model';
import { interiorPhoto } from './interiorPhoto';

type Live = PublicEntry & { published: Content };
function applyIcon(element: Element, name: string | undefined) {
    const d = name && Object.hasOwn(icons, name) ? icons[name] : icons.layers;
    const target = element.querySelector('[data-glyph] path');
    if (target && target.getAttribute('d') !== d) target.setAttribute('d', d);
}

const normalise = (value: string) =>
    value
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '');
function photo(root: Element, id: string, content: Content) {
    const img = root.querySelector('img');
    if (!img) return;
    const { src, srcSet } = interiorPhoto(
        id,
        content.image,
        content.cover?.url,
    );
    if (srcSet) img.srcset = srcSet;
    else img.removeAttribute('srcset');
    if (src) img.src = src;
    else img.removeAttribute('src');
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

export function initInterior(root: HTMLElement, entries: PublicEntry[]) {
    if (root.dataset.bound) return;
    root.dataset.bound = 'true';
    const path = root.dataset.interior!;
    if (['products', 'privacy'].includes(path)) return;
    const lang: Lang = location.pathname.startsWith('/fr/') ? 'fr' : 'en';
    const concept = root.dataset.concept!;
    const portfolio = root.querySelector<HTMLElement>('[data-work-index]');
    const library = root.querySelector<HTMLElement>('[data-insights]');
    const apply = portfolio
        ? bindWork(portfolio)
        : library
          ? bindSearch(library)
          : () => {};
    const packList = root.querySelector<HTMLElement>(
        '[data-detail] [data-packages]',
    );
    if (packList) bindOffers(packList);
    const back = root.querySelector<HTMLAnchorElement>('[data-return-work]');
    const filter = new URLSearchParams(location.search).get('service');
    if (back && filter && filter === back.dataset.returnWork)
        back.search = '?service=' + filter;
    apply();

    function render(items: Live[]) {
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
                photo(story, 'story', current);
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
