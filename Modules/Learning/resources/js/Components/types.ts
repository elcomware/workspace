export type Organization = { id: number; name: string; slug: string };
export type Kind = 'programme' | 'course' | 'module' | 'unit' | 'lesson';
export type TeachingContent = {
    format: 'plain' | 'rich';
    settings?: {
        framework?: string | null;
        duration_minutes?: number | null;
        competencies?: string[];
        required?: boolean;
        prerequisites?: number[];
    };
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
export type AuthorPreview = {
    index: number;
    title: string;
    kind: 'image' | 'video' | 'audio';
    url: string;
};
export type Selected = {
    id: number;
    kind: Kind;
    sourceLocale: string;
    translation: Translation | null;
    source: Translation | null;
    statuses: { locale: string; state: string }[];
    previewResources: AuthorPreview[];
    sourcePreviewResources: AuthorPreview[];
    prerequisiteChoices: { id: number; title: string | null }[];
};
export type CatalogueRow = {
    id: number;
    rootId: number;
    kind: Kind;
    title: string | null;
    state: string | null;
    published: boolean;
    description: string;
    locales: string[];
    lessons: number;
    reviewed: number;
    enrolments: number;
    modes: string[];
    coverUrl: string | null;
};
export type Catalogue = {
    rows: CatalogueRow[];
    total: number;
    page: number;
    lastPage: number;
    perPage: number;
    metrics: {
        activeLearners: number;
        publishedCourses: number;
        cohorts: number;
        awaiting: number;
    };
    next: {
        id: number;
        offeringId: number;
        title: string;
        course: string;
        startsAt: string;
        coverUrl: string | null;
    } | null;
    languages: string[];
    filters: {
        kind: string;
        delivery: string;
        language: string;
        status: string;
    };
};
