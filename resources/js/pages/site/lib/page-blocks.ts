import { siteImage } from '@/lib/media-slots';
export type Translation = { en: string; fr: string };
export type PageCopy = {
    marker: string;
    title: string;
    text: string;
    action: string;
    alt: string;
};
export type PageBlock = {
    id: string;
    kind: 'built-in' | 'text' | 'feature' | 'callout' | 'download';
    section?: string | null;
    spacing?: 'compact' | 'normal' | 'spacious';
    align?: 'start' | 'center';
    anchor?: string;
    visible: boolean;
    en: PageCopy;
    fr: PageCopy;
    icon: string;
    media?: import('@/components/design-system/MediaPicker').MediaRef[];
    image: string;
    href: string;
    offerCode?: string;
    pattern: 'none' | 'grid' | 'lines' | 'dots';
    tone: 'paper' | 'ink' | 'soft' | 'gold';
    flipped: boolean;
};
export type Layout = {
    id: string;
    title: Translation;
    slug: string;
    blocks: PageBlock[];
};
export const images: Record<string, string> = {
    atelier: 'Studio desk',
    kit: 'Brand kit',
    console: 'Software',
    school: 'Reception',
    identity: 'Stationery',
    environment: 'Shared space',
    technology: 'Digital tools',
    studio: 'Studio',
};
export function catalogueOfferAction(language: 'en' | 'fr') {
    return language === 'fr' ? 'Demander cette offre' : 'Request this offer';
}

export function imageURL(key: string, small = false) {
    if (!Object.hasOwn(images, key)) return '';
    if (['atelier', 'kit', 'console'].includes(key)) return siteImage(key);
    return siteImage(key, small ? 640 : 1024);
}
function hasUnsafeUrlChar(value: string): boolean {
    for (let i = 0; i < value.length; i += 1) {
        const code = value.charCodeAt(i);
        if (code <= 0x20 || value[i] === '\\') return true;
    }
    return false;
}

export function pageHref(raw: string, language: 'en' | 'fr') {
    const url = raw.trim();
    if (!url || hasUnsafeUrlChar(url)) return '';
    if (url.startsWith('/') && !url.startsWith('//')) {
        if (
            new URL(url, 'https://elcomware.invalid').pathname !==
            url.split(/[?#]/)[0]
        )
            return '';
        return url
            .replace(/^\/(?:en|fr)\/?(?=$|[?#])/, '/' + language + '/')
            .replace(/^\/(?=$|[?#])/, '/' + language + '/')
            .replace(/^\/(?:en|fr)\//, '/' + language + '/');
    }
    if (/^#[\w-]+$/.test(url)) return url;
    if (!/^https:\/\//i.test(url)) return '';
    try {
        const link = new URL(url);
        if (link.protocol === 'https:' && !link.username && !link.password)
            return link.href;
    } catch {
        return '';
    }
    return '';
}
