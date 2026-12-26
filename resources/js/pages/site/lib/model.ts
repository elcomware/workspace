// Public-site types and helpers ported from the prototype's office/model.ts.
import { publicFormats } from './localeConfig';
export type Lang = 'en' | 'fr';
export type Service = 'identity' | 'technology' | 'environment' | 'unsure';
export type EntryKind =
    | 'home'
    | 'story'
    | 'service'
    | 'offer'
    | 'work'
    | 'article';
export type Copy = {
    title: string;
    summary: string;
    body: string;
    promotionAction?: string;
    promotionHeadline?: string;
    promotionDescription?: string;
    promotionExample?: string;
    promotionCaption?: string;
    before?: string;
    deliverables?: string;
    after?: string;
};
export type HeroStyle = 'film' | 'cover' | 'gallery' | 'split';
export type Content = {
    heroStyle?: HeroStyle;
    heroShade?: number;
    icon?: string;
    category?: 'identity' | 'website' | 'technology' | 'environment';
    en: Copy;
    fr: Copy;
    cover?: import('@/components/design-system/MediaPicker').MediaRef | null;
    og?: import('@/components/design-system/MediaPicker').MediaRef | null;
    image: string;
    price: number;
    service: Service;
};
export type PublicEntry = {
    id: string;
    kind: EntryKind;
    published: Content | null;
    updated: string;
    paths?: Partial<Record<Lang, string>> | null;
};
export type Job = {
    id: string;
    title: string;
    description: string;
    unit: string;
    location: string;
    closing: string;
    stages: string[];
    standardStages?: boolean;
    criteria: string[];
    status: 'Draft' | 'Published' | 'Closed';
};
export const money = (n: number, lang: Lang) => publicFormats(lang).money(n);

/** Public Catalogue aliases only; never create a URL for an unsafe legacy code. */
export const offerDetailPath = (lang: Lang, id: string, title: string) =>
    /^[a-zA-Z0-9-]{1,48}$/.test(id) && title.trim()
        ? `/${lang}/offers/${id}/`
        : null;

/** Canonical published editorial path; no browser URL reconstruction from translated titles. */
export function publicEditorialHref(
    entry: PublicEntry | undefined,
    lang: Lang,
): string | null {
    const path = entry?.paths?.[lang];
    const section =
        entry?.kind === 'service'
            ? 'services'
            : entry?.kind === 'work'
              ? 'work'
              : entry?.kind === 'article'
                ? 'insights'
                : null;
    return section &&
        typeof path === 'string' &&
        new RegExp('^' + section + '/[A-Za-z0-9_-]{1,120}$').test(path)
        ? '/' + lang + '/' + path + '/'
        : null;
}
