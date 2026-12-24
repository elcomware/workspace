// Public-site types and helpers ported from the prototype's office/model.ts.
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
export const money = (n: number) =>
    new Intl.NumberFormat(
        typeof document === 'undefined'
            ? 'fr-FR'
            : document.documentElement.dataset.region || 'fr-FR',
    ).format(n) + ' FCFA';

/** Public Catalogue aliases only; never create a URL for an unsafe legacy code. */
export const offerDetailPath = (lang: Lang, id: string, title: string) =>
    /^[a-zA-Z0-9-]{1,48}$/.test(id) && title.trim()
        ? `/${lang}/offers/${id}/`
        : null;
