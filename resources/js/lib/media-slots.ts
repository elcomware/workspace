import { router, usePage } from '@inertiajs/react';

/**
 * Stable media keys (brand.logo.horizontal, site.image.studio, site.film.home,
 * site.download.letterhead.en, og.default) resolved on the server to the
 * published public URL of the library item an editor assigned. They arrive once
 * per request as the shared `mediaSlots` prop; nothing is fetched per image.
 */
export type MediaSlot = {
    key: string;
    url: string;
    type: string;
    width: number | null;
    height: number | null;
    /** pixel width => public URL, smallest first */
    variants: Record<string, string>;
    srcset: string | null;
    preview: string | null;
    poster: string | null;
    sources: { url: string; type: string }[];
    /** original file name, used as the download name */
    name: string | null;
};

type SlotMap = Record<string, MediaSlot>;

let current: SlotMap = {};

function bind(value: unknown) {
    if (value && typeof value === 'object' && !Array.isArray(value)) {
        current = value as SlotMap;
    } else if (Array.isArray(value)) {
        current = {};
    }
}

if (typeof document !== 'undefined') {
    const raw = document.querySelector('script[data-page="app"]')?.textContent;
    if (raw) {
        try {
            bind(
                (JSON.parse(raw) as { props?: { mediaSlots?: unknown } }).props
                    ?.mediaSlots,
            );
        } catch {
            // The page payload is bound again on the first navigation.
        }
    }
    router.on('navigate', (event) => {
        bind((event.detail.page.props as { mediaSlots?: unknown }).mediaSlots);
    });
}

/** The slots of the current page, for components that re-render on navigation. */
export function useMediaSlots(): SlotMap {
    const slots = (usePage().props as { mediaSlots?: unknown }).mediaSlots;
    bind(slots);

    return current;
}

export function slot(key: string): MediaSlot | undefined {
    return current[key];
}

/** Public URL of a slot, '' when nothing is assigned. With a width: the smallest variant at least that wide. */
export function slotUrl(key: string, width?: number): string {
    const found = current[key];
    if (!found) return '';
    if (width === undefined) return found.url;
    const sizes = Object.keys(found.variants)
        .map(Number)
        .sort((a, b) => a - b);
    const pick = sizes.find((size) => size >= width) ?? sizes[sizes.length - 1];

    return pick === undefined ? found.url : found.variants[String(pick)];
}

/** `src`/`srcSet` for an <img>; undefined parts are left out so React never renders src="". */
export function slotImg(key: string, width?: number) {
    const found = current[key];

    return {
        src: slotUrl(key, width) || undefined,
        srcSet: found?.srcset ?? undefined,
    };
}

/** A website image by its short name ("studio", "identity", "kit", …). */
export const siteImage = (name: string, width?: number) =>
    slotUrl('site.image.' + name, width);

export const siteImageSet = (name: string, width = 1024) =>
    slotImg('site.image.' + name, width);

/** Download file of the public resources page for one locale, with its preview. */
export function siteDownload(id: string, locale: string) {
    const found = current['site.download.' + id + '.' + locale];

    return found
        ? {
              url: found.url,
              preview: found.preview,
              name: found.name,
              type: found.type,
          }
        : undefined;
}

/** Brand logo that follows the surface: inverse on dark backgrounds. */
export const brandLogo = (inverse = false) =>
    slotUrl(
        inverse ? 'brand.logo.horizontal.inverse' : 'brand.logo.horizontal',
    ) || (inverse ? '/brand/logo-inverse.svg' : '/brand/logo.svg');

export const brandMark = (inverse = false) =>
    slotUrl(inverse ? 'brand.mark.inverse' : 'brand.mark') ||
    brandLogo(inverse);

/** "technology-640" or "kit": a website image by file stem, as older content refers to it. */
export function siteImageFile(file: string): string {
    const sized = /^(.+)-(\d+)$/.exec(file);

    return sized ? siteImage(sized[1], Number(sized[2])) : siteImage(file);
}

/** Stable address of a slot's file that answers with its real file name (works inside stored page content). */
export const slotRoute = (key: string) => '/media/slot/' + key;

export const downloadRoute = (id: string, locale: string) =>
    slotRoute('site.download.' + id + '.' + locale);
