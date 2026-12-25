export type Organization = { id: number; name: string; slug: string };
export type Kind = 'programme' | 'course' | 'module' | 'unit' | 'lesson';
export type TeachingContent = {
    format: 'plain' | 'rich';
    outcomes: { level: string; text: string }[];
    activities: { stage: string; minutes: number; text: string }[];
    resources: { kind: string; title: string; url: string }[];
    cover?: {
        item_id: number;
        title: string;
        version_id?: number;
        asset_id?: number;
    } | null;
    native_resources?: {
        item_id: number;
        version_id?: number;
        asset_id?: number;
        title: string;
        caption?: string;
        transcript?: string;
        captions?: { locale: string; vtt: string }[];
    }[];
};
export type Translation = {
    locale: string;
    title: string;
    notes: string;
    content: TeachingContent | null;
    revision: number;
    state: string;
};
export type Node = {
    id: number;
    kind: Kind;
    parentId: number | null;
    title: string | null;
    state: string;
};
export type Selected = {
    id: number;
    kind: Kind;
    sourceLocale: string;
    translation: Translation | null;
    source: Translation | null;
    statuses: { locale: string; state: string }[];
};
export type Catalogue = {
    rows: {
        id: number;
        kind: Kind;
        source_locale: string;
        title: string | null;
        source_title: string | null;
        state: string | null;
    }[];
    total: number;
    page: number;
    lastPage: number;
};
