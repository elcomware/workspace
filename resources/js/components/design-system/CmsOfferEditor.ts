import type { RefObject } from 'react';
import type { Content, Copy, Entry, Lang } from './cmsModel';
import type { CmsSaveAction } from './CMS';

export type CmsOfferEditorViewProps = {
    item?: Entry;
    draft: Content;
    language: Lang;
    setLanguage: (language: Lang) => void;
    change: (content: Content) => void;
    edit: (field: keyof Copy, value: string) => void;
    changed: boolean;
    stale: boolean;
    saving: boolean;
    canManage: boolean;
    liveDraft: boolean;
    compare: boolean;
    setCompare: (compare: boolean) => void;
    error: string;
    storageError: boolean;
    save: (action: CmsSaveAction) => Promise<void>;
    discard: () => void;
    keepEdits: () => void;
    goBack: () => void;
    liveUrl: (language: Lang) => string | null;
    formRef: RefObject<HTMLDivElement | null>;
};
