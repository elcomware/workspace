import type { Content, Copy, Entry, EntryKind, Lang } from './cmsModel';
import type { CmsLocaleOption } from './CmsLocalePicker';

export const CMS_LANGUAGES = ['en', 'fr'] as const satisfies readonly Lang[];
export const CMS_LANGUAGE_NAMES: Record<Lang, string> = {
    en: 'English',
    fr: 'French',
};

export function cmsCopyComplete(copy: Copy, kind: EntryKind): boolean {
    return Boolean(
        copy.title.trim() &&
        copy.summary.trim() &&
        (!['article', 'work', 'offer'].includes(kind) || copy.body.trim()),
    );
}

export function cmsCopyPresent(copy: Copy): boolean {
    return Boolean(
        copy.title.trim() || copy.summary.trim() || copy.body.trim(),
    );
}

/** Publication and completion are independent: a partial new draft can
 * coexist with a complete published copy in the same locale. */
export function cmsLocaleStatus(
    draft: Content,
    live: Content | null | undefined,
    lang: Lang,
): CmsLocaleOption<Lang>['status'] {
    if (live && cmsCopyPresent(live[lang])) {
        return JSON.stringify(live[lang]) === JSON.stringify(draft[lang])
            ? 'published'
            : 'draft';
    }
    if (!cmsCopyPresent(draft[lang])) return 'missing';
    return 'draft';
}

export function cmsEntryLocaleStatus(entry: Entry, lang: Lang) {
    return cmsLocaleStatus(entry.draft, entry.published, lang);
}

/** Return a completion fraction only when all supplied counts are consistent.
 * Unknown, zero support or impossible counts have no percentage. */
export function cmsCompletionRatio(
    progress: { completed: number; total: number } | undefined,
    supportedCount: number,
): number | null {
    if (
        !progress ||
        !Number.isInteger(progress.completed) ||
        !Number.isInteger(progress.total) ||
        progress.total <= 0 ||
        progress.total !== supportedCount ||
        progress.completed < 0 ||
        progress.completed > progress.total
    )
        return null;
    return progress.completed / progress.total;
}
