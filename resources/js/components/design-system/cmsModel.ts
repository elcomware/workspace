import { type Formatter } from '@/lib/format';
import type { ProductCategory } from '@/lib/product-categories';
// Content types of the prototype's website CMS (office/model.ts), shared by the
// Publishing (website content) and Catalogue (offers & pricing) screens.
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
    product_category?: ProductCategory | null;
    en: Copy;
    fr: Copy;
    cover?: import('@/components/design-system/MediaPicker').MediaRef | null;
    og?: import('@/components/design-system/MediaPicker').MediaRef | null;
    image: string;
    price: number;
    service: Service;
};
export type Entry = {
    id: string;
    kind: EntryKind;
    draft: Content;
    published: Content | null;
    publishedAt?: string;
    history: { at: string; content: Content }[];
    updated: string;
};

export const uid = () => crypto.randomUUID();
export const now = () => new Date().toISOString();
export const money = (formatter: Formatter, n: number) => formatter.money(n);
export const serviceNames: Record<Service, string> = {
    identity: 'Brand & identity',
    technology: 'Websites, software & spaces',
    environment: 'Installation & training',
    unsure: 'Combined brief',
};
